<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Facility;
use App\Models\Product;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Task;
use App\Models\User;
use App\Models\Offer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ExecutionRequest;
use App\Models\ExecutionBid;
use App\Models\FacilityDocument;
use App\Models\Lead;
use App\Models\LeadActivity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use App\Models\MaintenanceRequest;

class FacilityController extends Controller
{
    protected function createFacilityMinimalFromRequest(Request $request): Facility
    {
        $data = $request->validate(\App\Support\Translations::rules(['name']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'facility_category_id' => 'required|exists:facility_categories,id',
        ]);
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first();
        unset($data['translations']);

        $data['owner_user_id'] = Auth::id();

        $facility = Facility::create($data);
        \App\Support\Translations::sync($facility, $request->input('translations'), ['name']);
        $facility->users()->syncWithoutDetaching([Auth::id()]);

        $user = Auth::user();
        if ($user && method_exists($user, 'hasRole') && method_exists($user, 'assignRole') && !$user->hasRole('facility')) {
            $user->assignRole('facility');
        }

        return $facility;
    }

    protected function createFacilityFromRequest(Request $request): Facility
    {
        $request->validate(\App\Support\Translations::rules(['name']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string',
            'address' => 'required|string',
            'phone_number' => 'required|string',
            'email' => 'required|email',
            'website' => 'nullable|url',
            'facility_category_id' => 'required|exists:facility_categories,id',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'cover_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'google_maps_url' => 'nullable|url',
            'facebook' => 'nullable|url',
            'twitter' => 'nullable|url',
            'instagram' => 'nullable|url',
            'linkedin' => 'nullable|url',
            'snapchat' => 'nullable|string',
            'tiktok' => 'nullable|string',
            'pinterest' => 'nullable|url',
            'youtube' => 'nullable|url',
            'whatsapp_number' => 'nullable|string',
            'telegram' => 'nullable|string',
            'working_hours' => 'nullable|string',
        ]);

        $facilityData = $request->except(['logo', 'cover_image', 'translations']);
        if ($request->has('translations')) {
            $facilityData['name'] = collect($request->input('translations'))->pluck('name')->filter()->first();
        }
        $facilityData['owner_user_id'] = Auth::id();

        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('facilities/logos', 'public');
            $facilityData['logo'] = $logoPath;
        }

        if ($request->hasFile('cover_image')) {
            $coverPath = $request->file('cover_image')->store('facilities/covers', 'public');
            $facilityData['cover_image'] = $coverPath;
        }

        $facility = Facility::create($facilityData);
        \App\Support\Translations::sync($facility, $request->input('translations'), ['name']);
        $facility->users()->syncWithoutDetaching([Auth::id()]);

        $user = Auth::user();
        if ($user && method_exists($user, 'hasRole') && method_exists($user, 'assignRole') && !$user->hasRole('facility')) {
            $user->assignRole('facility');
        }

        return $facility;
    }

    /**
     * عرض لوحة تحكم المنشأة
     */
    public function dashboard(Request $request)
    {
        $user = Auth::user();
        $facility = $user->facilities()->first();

        // The company dashboard shows money and the whole business: team members start in their own space
        if ($facility && !\App\Support\FacilityAccess::isOwnerLevel($user, $facility)) {
            return redirect()->route('facility.users.employee-dashboard');
        }

        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // Redirect to enhanced home-v2 when feature flag is enabled (?v1=1 bypasses to the classic dashboard).
        // Contracting and holding (lifecycle) companies stay here: the owner summary and the development
        // section live only on this page, and the light home would hide them.
        $panelCategory = $facility->facilityCategory;
        $hasOwnerPanel = !$panelCategory || $panelCategory->isContracting() || !$panelCategory->isRealEstate();
        if (config('features.facility_home_v2') && !$hasOwnerPanel && !$request->boolean('v1')) {
            return redirect()->route('facility.home-v2');
        }

        $ownedExecutionRequestsQuery = ExecutionRequest::query()->where('facility_id', $facility->id);
        $ownedExecutionRequestIds = (clone $ownedExecutionRequestsQuery)->pluck('id');

        $stats = [
            // Execution / contracting KPIs
            'total_execution_requests' => (clone $ownedExecutionRequestsQuery)->count(),
            'open_execution_requests' => (clone $ownedExecutionRequestsQuery)->where('status', 'open')->count(),
            'total_execution_bids_received' => $ownedExecutionRequestIds->isEmpty()
                ? 0
                : ExecutionBid::whereIn('execution_request_id', $ownedExecutionRequestIds)->count(),
            'pending_execution_bids' => $ownedExecutionRequestIds->isEmpty()
                ? 0
                : ExecutionBid::whereIn('execution_request_id', $ownedExecutionRequestIds)->where('status', 'pending')->count(),
            'recent_execution_requests' => (clone $ownedExecutionRequestsQuery)
                ->with(['translations'])
                ->latest()
                ->take(5)
                ->get(),
            'recent_execution_bids' => $ownedExecutionRequestIds->isEmpty()
                ? collect()
                : ExecutionBid::whereIn('execution_request_id', $ownedExecutionRequestIds)
                    ->with(['request.translations', 'executorFacility'])
                    ->latest()
                    ->take(5)
                    ->get(),

            // Keep existing accounting/admin stats (still useful for facilities)
            'total_contracts' => $facility->contracts()->count(),
            'total_tasks' => $facility->tasks()->count(),
            'total_employees' => $facility->users()->count(),
            'total_users' => $facility->users()->count(),
            'total_invoices' => $facility->invoices()->count(),
            'total_payments' => $facility->payments()->count(),
            'recent_tasks' => $facility->tasks()->with(['users'])->latest()->take(5)->get(),
            'completed_tasks' => $facility->tasks()->where('status', 'done')->count(),
            'unread_notifications' => $user->unreadNotifications()->count(),
        ];

        $category = $facility->facilityCategory;
        $isRealEstate = $category?->isRealEstate() ?? true;
        $isContracting = $category?->isContracting() ?? true;

        if (!$isRealEstate && !$isContracting) {
            $isRealEstate = $isContracting = true;
        }

        if ($isRealEstate) {
            $stats = array_merge($stats, $this->realEstateDashboardStats($facility));
        }

        if ($isContracting) {
            $stats['owner'] = $this->contractingOwnerStats($facility);
        }

        // A developer (real-estate or hybrid company with development projects) sees unit sales, escrow and progress first
        $developer = $isRealEstate ? app(\App\Services\RealEstateService::class)->developerDashboard($facility->id) : null;

        return view('facility.dashboard', compact('facility', 'stats', 'isRealEstate', 'isContracting', 'developer'));
    }

    /**
     * What a contracting company owner wants to see first: running projects,
     * money to collect, open quotes, purchasing in flight, and what is late.
     */
    private function contractingOwnerStats(Facility $facility): array
    {
        $today = now()->toDateString();

        $projectsQuery = \App\Models\Product::query()
            ->where('facility_id', $facility->id)
            ->projects();

        // open receivables: read from the (facility, deleted_at, due_date, …) covering index
        $openInvoices = fn () => \App\Support\Performance\IndexHint::force(\App\Services\FinancialStatsService::arInvoices($facility), 'invoices', 'inv_facility_open_cover')
            ->where('remaining_amount', '>', 0)
            ->whereNotIn('status', ['paid', 'cancelled', 'draft']);

        $quotesQuery = \App\Models\Quote::query()->where('facility_id', $facility->id);
        $drafts = fn ($query) => $query->where('facility_id', $facility->id)->where('status', 'draft');
        $poQuery = \App\Models\PurchaseOrder::query()->where('facility_id', $facility->id);

        return [
            'projects_count' => (clone $projectsQuery)->count(),
            'projects' => (clone $projectsQuery)
                ->with(['translations', 'lifecycleStage.translations'])
                ->latest()
                ->take(5)
                ->get(),
            'receivables' => (float) $openInvoices()->sum('remaining_amount'),
            'overdue_amount' => (float) $openInvoices()->where('due_date', '<', $today)->sum('remaining_amount'),
            'overdue_invoices' => $openInvoices()
                ->where('due_date', '<', $today)
                ->orderBy('due_date')
                ->take(5)
                ->get(['id', 'invoice_number', 'remaining_amount', 'due_date']),
            'draft_invoices' => \App\Services\FinancialStatsService::arInvoices($facility)->where('status', 'draft')->count(),
            'draft_invoices_total' => (float) \App\Services\FinancialStatsService::arInvoices($facility)->where('status', 'draft')->sum('remaining_amount'),
            'open_quotes' => (clone $quotesQuery)->whereIn('status', ['draft', 'sent'])->count(),
            'draft_quotes' => (clone $quotesQuery)->where('status', 'draft')->latest()->take(3)->get(['id', 'quote_number', 'title', 'client_name']),
            'open_pos' => (clone $poQuery)->whereIn('status', ['draft', 'sent'])->count(),
            'open_pos_total' => (float) (clone $poQuery)->whereIn('status', ['draft', 'sent'])->sum('total'),
            'open_tasks' => $facility->tasks()->whereIn('status', ['open', 'assigned', 'in_progress'])->count(),
            'overdue_tasks' => $facility->tasks()
                ->whereIn('status', ['open', 'assigned', 'in_progress'])
                ->whereNotNull('deadline')
                ->where('deadline', '<', now())
                ->with(['users', 'translations'])
                ->orderBy('deadline')
                ->take(5)
                ->get(),
            'tenders_in_progress' => \App\Models\FacilityTender::query()
                ->where('facility_id', $facility->id)
                ->whereIn('status', ['draft', 'analyzed'])
                ->latest()
                ->take(3)
                ->get(['id', 'title', 'status']),
            'cash' => $this->contractingCashFlow($facility),
            'expiring_docs' => \App\Models\Employee::where('facility_id', $facility->id)
                ->active()
                ->with('translations')
                ->get()
                ->flatMap(fn ($e) => collect($e->expiringDocuments(30))->map(fn ($d) => $d + ['employee' => $e]))
                ->sortBy('days')
                ->values(),
            // Bank guarantees expiring within 30 days or expired without being released
            'expiring_guarantees' => \App\Models\BankGuarantee::where('facility_id', $facility->id)->expiringWithin(30)
                ->with('translations')->orderBy('expiry_date')->take(5)->get(),
            // Contracting core: projects behind schedule, certificates and variation orders awaiting approval
            'late_projects' => \App\Models\ProjectPhase::where('facility_id', $facility->id)->get()
                ->groupBy('product_id')
                ->map(fn ($ph, $pid) => ['id' => $pid, 'late' => $ph->filter->is_late->count()])
                ->filter(fn ($r) => $r['late'] > 0)
                ->take(4)
                ->map(fn ($r) => $r + ['project' => \App\Models\Product::with('translations')->find($r['id'])])
                ->filter(fn ($r) => $r['project'])
                ->values(),
            'approval_projects' => \App\Models\Product::where('facility_id', $facility->id)
                ->where(fn ($query) => $query->whereHas('paymentCertificates', $drafts)->orWhereHas('variationOrders', $drafts))
                ->withCount(['paymentCertificates as certificate_count' => $drafts, 'variationOrders as variation_count' => $drafts])
                ->with('translations')
                ->orderBy('id')
                ->get(),
            // Amounts above a member's approval limit, waiting for the chain to reach the owner
            'amount_approvals' => \App\Models\Approval::where('facility_id', $facility->id)->where('status', 'pending')
                ->whereIn('type', array_keys(\App\Support\ApprovalChain::TYPES))
                ->selectRaw('count(*) c, coalesce(sum(amount), 0) s')->first(),
            // Team requests (quality check, supplier sample, stage move…) waiting for a decision
            'pending_approvals' => \App\Models\Approval::where('status', 'pending')
                ->where('approvable_type', \App\Models\Product::class)
                ->whereIn('approvable_id', \App\Models\Product::where('facility_id', $facility->id)->select('id'))
                ->with('requester')
                ->latest()->take(5)->get(),
            'setup' => [
                ['done' => (clone $projectsQuery)->exists(), 'label' => __('أضف أول مشروع'), 'hint' => __('كل أعمالك تجمع تحت المشروع: العقود والمشتريات والزيارات.'), 'url' => route('facility.projects.create'), 'icon' => 'fa-helmet-safety'],
                ['done' => (clone $quotesQuery)->exists(), 'label' => __('جهز أول عرض سعر'), 'hint' => __('وعند قبوله حوله إلى مشروع وعقد بضغطة واحدة.'), 'url' => route('facility.quotes.create'), 'icon' => 'fa-file-signature'],
                ['done' => $facility->users()->count() > 1, 'label' => __('أضف فريقك'), 'hint' => __('لتوزيع المهام والزيارات عليهم.'), 'url' => route('facility.users.create'), 'icon' => 'fa-users'],
                ['done' => (clone $poQuery)->exists(), 'label' => __('أصدر أول أمر شراء'), 'hint' => __('تحمل تكلفة المواد على المشروع تلقائيا.'), 'url' => route('facility.procurement.create'), 'icon' => 'fa-cart-plus'],
                ['done' => \App\Services\FinancialStatsService::arInvoices($facility)->whereNotIn('status', ['draft', 'cancelled'])->exists(), 'label' => __('اعتمد أول فاتورة للعميل'), 'hint' => __('الفواتير المسودة لا تدخل في المستحقات ولا في التدفق النقدي.'), 'url' => route('facility.invoices.index'), 'icon' => 'fa-file-invoice'],
            ],
        ];
    }

    /**
     * This month's cash picture: what came in, what is still expected in (incl. overdue),
     * and what we owe suppliers (open purchase orders + vendor bills due by month end).
     */
    private function contractingCashFlow(Facility $facility): array
    {
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();

        $collected = (float) \App\Services\FinancialStatsService::arPayments($facility)
            ->where('status', 'confirmed')
            ->whereBetween('payment_date', [$start, $end])
            ->sum('amount');

        $expectedIn = (float) \App\Support\Performance\IndexHint::force(\App\Services\FinancialStatsService::arInvoices($facility), 'invoices', 'inv_facility_open_cover')
            ->where('remaining_amount', '>', 0)
            ->whereNotIn('status', ['paid', 'cancelled', 'draft'])
            ->where('due_date', '<=', $end->toDateString())
            ->sum('remaining_amount');

        // A developer's unit buyers pay through sale instalments, not invoices
        if (\Illuminate\Support\Facades\Schema::hasTable('re_collections')) {
            $collected += (float) \Illuminate\Support\Facades\DB::table('re_collections')->where('facility_id', $facility->id)
                ->where('kind', 'price')->whereBetween('collection_date', [$start->toDateString(), $end->toDateString()])->sum('amount');
            $expectedIn += (float) \Illuminate\Support\Facades\DB::table('re_installments as i')
                ->join('re_sales as s', 's.id', '=', 'i.re_sale_id')
                ->where('s.facility_id', $facility->id)->where('s.status', '!=', 'cancelled')
                ->whereNotNull('i.due_date')->whereDate('i.due_date', '<=', $end->toDateString())
                ->whereColumn('i.paid_amount', '<', 'i.amount')
                ->sum(\Illuminate\Support\Facades\DB::raw('i.amount - i.paid_amount'));
        }

        $bills = (float) \App\Support\Performance\IndexHint::force(\App\Services\FinancialStatsService::apInvoices($facility), 'invoices', 'inv_facility_open_cover')
            ->where('remaining_amount', '>', 0)
            ->whereNotIn('status', ['draft', 'paid', 'cancelled'])
            ->where('due_date', '<=', $end->toDateString())
            ->sum('remaining_amount');

        // Purchase orders already billed are covered by the vendor bills above.
        $pos = (float) \App\Models\PurchaseOrder::where('facility_id', $facility->id)
            ->where('status', 'sent')
            ->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '<=', $end))
            ->sum('total');

        $expectedOut = $bills + $pos;

        return [
            'month' => now()->translatedFormat('F Y'),
            'collected' => $collected,
            'expected_in' => $expectedIn,
            'expected_out' => $expectedOut,
            'net' => $collected + $expectedIn - $expectedOut,
        ];
    }

    private function realEstateDashboardStats(Facility $facility): array
    {
        $today = now();
        $confirmedPayments = fn () => \App\Services\FinancialStatsService::arPayments($facility)->where('status', 'confirmed');
        // Drafts are not sent to anyone yet, so they are neither receivable nor overdue (same rule as the owner summary)
        $openInvoices = fn () => \App\Support\Performance\IndexHint::force(\App\Services\FinancialStatsService::arInvoices($facility), 'invoices', 'inv_facility_open_cover')->where('remaining_amount', '>', 0)->whereNotIn('status', ['paid', 'cancelled', 'draft']);

        $revenueTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $today->copy()->subMonths($i);
            $revenueTrend[$month->format('Y-m')] = (float) $confirmedPayments()
                ->whereYear('payment_date', $month->year)
                ->whereMonth('payment_date', $month->month)
                ->sum('amount');
        }

        $overdueInvoices = $openInvoices()->where('due_date', '<', $today->toDateString());
        $overdueContracts = (clone $overdueInvoices)->whereNotNull('contract_id')->distinct()->count('contract_id');
        $overdueAmount = (float) (clone $overdueInvoices)->sum('remaining_amount');

        $totalProperties = $facility->products()->count();

        // Occupancy and vacancy count units only: leaf nodes that are not projects and not sold or reserved
        // off-plan, so a holding company's projects and buyers' flats are not shown as empty property.
        $nodes = $facility->products()->get(['id', 'parent_id']);
        $parentIds = $nodes->pluck('parent_id')->filter()->unique();
        $leafIds = $nodes->reject(fn ($p) => $parentIds->contains($p->id))->pluck('id');
        $projectLeafIds = $leafIds->isEmpty() ? collect() : \App\Models\Product::whereIn('id', $leafIds)->projects()->pluck('id');
        $soldUnitIds = \Illuminate\Support\Facades\Schema::hasTable('re_sales')
            ? \Illuminate\Support\Facades\DB::table('re_sales')->where('facility_id', $facility->id)->where('status', '!=', 'cancelled')->pluck('unit_product_id')
            : collect();
        $unitIds = $leafIds->diff($projectLeafIds)->diff($soldUnitIds)->values();
        $rentedProperties = $unitIds->isEmpty() ? 0 : \App\Models\Contract::where('facility_id', $facility->id)
            ->where('status', 'active')
            ->whereIn('product_id', $unitIds)
            ->distinct()
            ->count('product_id');
        $rentableUnits = $unitIds->count();

        $leadIds = $facility->leads()->pluck('id');
        $followupsToday = LeadActivity::with('lead')
            ->whereIn('lead_id', $leadIds)
            ->whereNull('completed_at')
            ->whereBetween('follow_up_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->orderBy('follow_up_at');

        $suggestions = collect();
        if ($overdueAmount > 0) {
            $suggestions->push((object) [
                'icon' => 'fa-triangle-exclamation', 'color' => 'danger',
                'text' => __('لديك فواتير متأخرة بقيمة ') . number_format($overdueAmount, 0) . __(' ر.س — تابع التحصيل'),
                'url' => route('facility.invoices.index'), 'action' => __('عرض الفواتير'), 'method' => 'GET',
            ]);
        }
        $vacant = $rentableUnits - $rentedProperties;
        if ($vacant > 0) {
            $suggestions->push((object) [
                'icon' => 'fa-door-open', 'color' => 'warning',
                'text' => __('وحدات شاغرة بلا عقد') . ' (' . $vacant . ') — ' . __('أنشئ عرضا لتسويقها'),
                'url' => route('facility.products.vacant'), 'action' => __('العروض'), 'method' => 'GET',
            ]);
        }

        $recentActivity = collect()
            ->merge($confirmedPayments()->latest()->take(4)->get()->map(fn ($p) => (object) [
                'color' => 'success', 'icon' => 'fa-money-bill-wave',
                'text' => __('دفعة مؤكدة ') . number_format($p->amount, 0) . __(' ر.س'), 'time' => $p->created_at,
            ]))
            ->merge($facility->bookings()->latest()->take(4)->get()->map(fn ($b) => (object) [
                'color' => 'warning', 'icon' => 'fa-calendar-check',
                'text' => __('طلب معاينة من ') . ($b->name ?: __('زائر')), 'time' => $b->created_at,
            ]))
            ->merge($facility->leads()->latest()->take(4)->get()->map(fn ($l) => (object) [
                'color' => 'primary', 'icon' => 'fa-user-plus',
                'text' => __('عميل محتمل جديد: ') . $l->name, 'time' => $l->created_at,
            ]))
            ->sortByDesc('time')
            ->take(6)
            ->values();

        return [
            'collected_month' => $revenueTrend[$today->format('Y-m')],
            'collected_prev_month' => $revenueTrend[$today->copy()->subMonth()->format('Y-m')],
            'collection_target' => null,
            'receivables_due' => (float) $openInvoices()->sum('remaining_amount'),
            'overdue_contracts' => $overdueContracts,
            'expected_next_month' => (float) $openInvoices()
                ->whereBetween('due_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])
                ->sum('remaining_amount'),
            'active_contracts' => $facility->contracts()->where('status', 'active')->count(),
            'occupancy' => ['total' => $rentableUnits, 'rented' => $rentedProperties],
            'suggestions' => $suggestions,
            'total_properties' => $totalProperties,
            'total_tenants' => $facility->tenants()->count(),
            'total_bookings' => $facility->bookings()->count(),
            'new_leads' => $facility->leads()->where('stage', Lead::STAGE_NEW)->count(),
            'due_followups' => (clone $followupsToday)->count(),
            'today_viewings' => $facility->bookings()->whereDate('preferred_date', $today->toDateString())->count(),
            'today_viewings_list' => $facility->bookings()
                ->with(['user', 'product'])
                ->whereDate('preferred_date', $today->toDateString())
                ->orderBy('preferred_time')
                ->take(5)
                ->get(),
            'due_followups_list' => $followupsToday->take(5)->get(),
            'recent_contracts' => $facility->contracts()->with(['tenant.translations', 'user'])->latest()->take(5)->get(),
            'recent_activity' => $recentActivity,
            'revenue_trend' => $revenueTrend,
            'contracts_by_status' => $facility->contracts()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
        ];
    }

    /**
     * لوحة منزلية خفيفة اختيارية (وراء علم) مع مؤشرات قراءة فقط وكاش
     */
    public function homeV2(Request $request)
    {
        $user = Auth::user();
        $facility = $user->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // Optional UI v2: derive time range filters (non-breaking)
        $useUiV2 = (bool) config('features.facility_ui_v2');
        $range = $useUiV2 ? ($request->query('range', '30d')) : null;
        $from = null; $to = null;
        if ($useUiV2) {
            $today = now()->endOfDay();
            switch ($range) {
                case 'today':
                    $from = now()->startOfDay(); $to = $today; break;
                case '7d':
                    $from = now()->subDays(6)->startOfDay(); $to = $today; break;
                case '30d':
                    $from = now()->subDays(29)->startOfDay(); $to = $today; break;
                case 'month':
                    $from = now()->startOfMonth(); $to = $today; break;
                default:
                    // custom support via from/to query (Y-m-d)
                    $from = $request->query('from') ? now()->parse($request->query('from'))->startOfDay() : now()->subDays(29)->startOfDay();
                    $to = $request->query('to') ? now()->parse($request->query('to'))->endOfDay() : $today;
                    $range = 'custom';
            }
        }

        $cacheKey = 'facility_home_v2_activity_'.$facility->id.'_'.md5(($range ?? 'default').'_'.($from?->toDateString() ?? '').'_'.($to?->toDateString() ?? ''));
        $stats = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($facility, $useUiV2, $from, $to) {
            $ownedExecutionRequestsQuery = ExecutionRequest::query()->where('facility_id', $facility->id);
            $ownedExecutionRequestIds = (clone $ownedExecutionRequestsQuery)->pluck('id');

            $totalExecutionRequests = (int) (clone $ownedExecutionRequestsQuery)->count();
            $openExecutionRequests = (int) (clone $ownedExecutionRequestsQuery)->where('status', 'open')->count();
            $totalBidsReceived = (int) ($ownedExecutionRequestIds->isEmpty()
                ? 0
                : ExecutionBid::whereIn('execution_request_id', $ownedExecutionRequestIds)->count());

            $activeContracts = (int) $facility->contracts()->where('status', 'active')->count();
            $openTasks = (int) $facility->tasks()->whereIn('status', ['open','assigned','in_progress'])->count();

            // Recent execution requests (instead of top/bottom products)
            $recentExecutionRequests = (clone $ownedExecutionRequestsQuery)
                ->with(['translations'])
                ->latest('created_at')
                ->take(10)
                ->get(['id','status','type','budget_min','budget_max','due_date','created_at']);

            return [
                // execution-focused
                'total_execution_requests' => $totalExecutionRequests,
                'open_execution_requests' => $openExecutionRequests,
                'total_execution_bids_received' => $totalBidsReceived,
                'total_contracts' => (int) $facility->contracts()->count(),
                'total_invoices_month' => (int) ($useUiV2
                    ? \App\Services\FinancialStatsService::arInvoices($facility)->when($from && $to, function($q) use ($from,$to){ $q->whereBetween('created_at', [$from,$to]); })->count()
                    : \App\Services\FinancialStatsService::arInvoices($facility)->whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->count()),
                'overdue_invoices' => (int) \App\Services\FinancialStatsService::arInvoices($facility)->where('status', 'overdue')->count(),
                'paid_amount_month' => (float) ($useUiV2
                    ? \App\Services\FinancialStatsService::arInvoices($facility)->where('status','paid')->when($from && $to, function($q) use ($from,$to){ $q->whereBetween('updated_at', [$from,$to]); })->sum('paid_amount')
                    : \App\Services\FinancialStatsService::arInvoices($facility)->where('status','paid')->whereYear('updated_at', now()->year)->whereMonth('updated_at', now()->month)->sum('paid_amount')),

                // new KPIs
                'active_contracts' => $activeContracts,
                'occupancy_percent' => $totalExecutionRequests > 0 ? round(($activeContracts / $totalExecutionRequests) * 100, 1) : 0,
                'open_tasks' => $openTasks,
                'appointments' => (function() use ($facility) {
                    try {
                        $today = now()->toDateString();
                        $upcomingTo = now()->addDays(7)->toDateString();
                        return [
                            'today' => (int) $facility->appointments()
                                ->whereDate('appointment_time', $today)
                                ->count(),
                            'upcoming' => (int) $facility->appointments()
                                ->where('status', 'scheduled')
                                ->whereDate('appointment_time', '>', $today)
                                ->whereDate('appointment_time', '<=', $upcomingTo)
                                ->count(),
                        ];
                    } catch (\Throwable $e) {
                        return ['today' => 0, 'upcoming' => 0];
                    }
                })(),

                // recent execution requests list
                'recent_execution_requests' => $recentExecutionRequests,

                // recent items (ids and small payload only)
                // Keep recent tasks/invoices only (bookings are real-estate specific)
                'recent_invoices' => $facility->invoices()
                    ->latest('invoices.created_at')
                    ->take(5)
                    ->get(['invoices.id','invoices.invoice_number','invoices.status','invoices.amount','invoices.created_at']),
                'recent_tasks' => $facility->tasks()->with('translations')->latest()->take(5)->get(['id','type','status','priority','created_at']),

                // lifecycle widgets (computed only)
                'lifecycle' => (function() use ($facility) {
                    if (!config('features.facility_lifecycle_widgets')) {
                        return null;
                    }
                    $data = [
                        'funnel_plus' => [
                            'views' => 0,
                            'favorites' => 0,
                            'bookings' => 0,
                            'offers' => 0,
                            'contracts' => 0,
                            'invoices' => 0,
                            'payments' => 0,
                        ],
                        'customer_stages' => [
                            'leads' => 0,
                            'negotiation' => 0,
                            'customers' => 0,
                            'active_payers' => 0,
                            'overdue_customers' => 0,
                        ],
                    ];

                    // Keep contracts/invoices/payments only; execution metrics are shown elsewhere
                    try { $data['funnel_plus']['contracts'] = (int) $facility->contracts()->count(); } catch (\Throwable $e) {}
                    try { $data['funnel_plus']['invoices'] = (int) $facility->invoices()->count(); } catch (\Throwable $e) {}
                    try { $data['funnel_plus']['payments'] = (int) $facility->payments()->count(); } catch (\Throwable $e) {}

                    // customer stages using distinct users across artifacts
                    // Facilities may not have bookings/offers in contracting mode; keep zeros
                    try {
                        $data['customer_stages']['customers'] = (int) $facility->contracts()->distinct('user_id')->count('user_id');
                    } catch (\Throwable $e) {}
                    try {
                        $data['customer_stages']['active_payers'] = (int) $facility->invoices()->where('status','paid')->distinct('user_id')->count('user_id');
                    } catch (\Throwable $e) {}
                    try {
                        $data['customer_stages']['overdue_customers'] = (int) $facility->invoices()->where('status','overdue')->distinct('user_id')->count('user_id');
                    } catch (\Throwable $e) {}

                    return $data;
                })(),

                // Next Best Action widget (counts only)
                'nba' => (function() use ($facility) {
                    if (!config('features.facility_nba_widget')) { return null; }
                    $today = now()->toDateString();
                    $data = [
                        'invoices_due_today' => 0,
                        'bookings_today' => 0,
                        'low_quality_products' => 0,
                        'stale_leads_7d' => 0,
                    ];
                    try { $data['invoices_due_today'] = (int) \App\Services\FinancialStatsService::arInvoices($facility)->whereDate('due_date', $today)->whereNotIn('status', ['draft', 'paid', 'cancelled'])->count(); } catch (\Throwable $e) {}
                    return $data;
                })(),
            ];
        });

        $filters = $useUiV2 ? [
            'enabled' => true,
            'range' => $range,
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
        ] : ['enabled' => false];

        return view('facility.home-v2', compact('facility', 'stats', 'filters'));
    }

    /**
     * عرض صفحة إنشاء منشأة
     */
    public function create()
    {
        $user = Auth::user();

        if ($user->facilities()->exists()) {
            return redirect()->route('facility.dashboard')
                ->with('error', __('لديك منشأة بالفعل'));
        }

        return redirect()->route('facility.onboarding.create');
    }

    public function onboardingCreate()
    {
        $user = Auth::user();

        if ($user->facilities()->exists()) {
            if (method_exists($user, 'hasRole') && method_exists($user, 'assignRole') && !$user->hasRole('facility')) {
                $user->assignRole('facility');
            }

            return redirect()->route('facility.dashboard');
        }

        $facilityCategories = \App\Models\FacilityCategory::where('is_active', true)->orderBy('order')->get();

        return view('auth.register-facility', compact('facilityCategories'));
    }

    /**
     * حفظ منشأة جديدة
     */
    public function store(Request $request)
    {
        $this->createFacilityMinimalFromRequest($request);

        return redirect()->route('facility.dashboard')
            ->with('success', __('تم إنشاء المنشأة بنجاح'));
    }

    public function onboardingStore(Request $request)
    {
        $user = Auth::user();

        if ($user->facilities()->exists()) {
            if (method_exists($user, 'hasRole') && method_exists($user, 'assignRole') && !$user->hasRole('facility')) {
                $user->assignRole('facility');
            }

            return redirect()->route('facility.dashboard');
        }

        // Accounts created by phone login are named after the phone number: take the owner's real name here
        if ($request->filled('owner_name')) {
            $request->validate(['owner_name' => 'string|max:120']);
            $user->update(['name' => trim($request->owner_name)]);
        }

        $this->createFacilityMinimalFromRequest($request);

        return redirect()->route('facility.dashboard')
            ->with('success', __('تم إنشاء المنشأة بنجاح'));
    }

    /**
     * عرض صفحة تعديل المنشأة
     */
    public function edit()
    {
        $facility = Auth::user()->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.onboarding.create');
        }

        return view('facility.edit', compact('facility'));
    }

    /**
     * تحديث بيانات المنشأة
     */
    public function update(Request $request)
    {
        $facility = Auth::user()->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $request->validate(\App\Support\Translations::rules(['name']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string',
            'address' => 'required|string',
            'phone_number' => 'required|string',
            'email' => 'required|email',
            'website' => 'nullable|url',
            'category_id' => 'required|exists:categories,id',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'cover_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'google_maps_url' => 'nullable|url',
            'facebook' => 'nullable|url',
            'twitter' => 'nullable|url',
            'instagram' => 'nullable|url',
            'linkedin' => 'nullable|url',
            'snapchat' => 'nullable|string',
            'tiktok' => 'nullable|string',
            'pinterest' => 'nullable|url',
            'youtube' => 'nullable|url',
            'whatsapp_number' => 'nullable|string',
            'telegram' => 'nullable|string',
            'working_hours' => 'nullable|string',
        ]);

        $facilityData = $request->except(['logo', 'cover_image', 'translations']);
        if ($request->has('translations')) {
            $facilityData['name'] = collect($request->input('translations'))->pluck('name')->filter()->first() ?? $facility->name;
        }

        // معالجة الشعار
        if ($request->hasFile('logo')) {
            // حذف الشعار القديم
            if ($facility->logo) {
                Storage::disk('public')->delete($facility->logo);
            }
            $logoPath = $request->file('logo')->store('facilities/logos', 'public');
            $facilityData['logo'] = $logoPath;
        }

        // معالجة صورة الغلاف
        if ($request->hasFile('cover_image')) {
            // حذف صورة الغلاف القديمة
            if ($facility->cover_image) {
                Storage::disk('public')->delete($facility->cover_image);
            }
            $coverPath = $request->file('cover_image')->store('facilities/covers', 'public');
            $facilityData['cover_image'] = $coverPath;
        }

        $facility->update($facilityData);
        \App\Support\Translations::sync($facility, $request->input('translations'), ['name']);

        return redirect()->route('facility.dashboard')
            ->with('success', __('تم تحديث بيانات المنشأة بنجاح'));
    }

    /**
     * عرض إحصائيات المنشأة
     */
    public function statistics()
    {
        $facility = Auth::user()->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $monthlyStats = [
            'products' => $facility->products()->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            'bookings' => $facility->bookings()->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            'contracts' => $facility->contracts()->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            'revenue' => \App\Services\FinancialStatsService::monthlyRevenue($facility, now()->year, now()->month),
        ];

        return view('facility.statistics', compact('facility', 'monthlyStats'));
    }

    /**
     * عرض إعدادات المنشأة
     */
    public function saveTarget(Request $request)
    {
        $facility = $request->user()->mainFacility();
        abort_unless($facility, 404);
        $facility->update($request->validate(['collection_target' => 'present|nullable|numeric|min:0']));
        return back()->with('success', __('تم حفظ هدف التحصيل'));
    }

    public function settings()
    {
        $facility = Auth::user()->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $category = $facility->facilityCategory;
        $isRealEstate = $category?->isRealEstate() ?? true;
        $isContracting = $category?->isContracting() ?? true;
        if (!$isRealEstate && !$isContracting) {
            $isRealEstate = true;
        }

        return view('facility.settings', compact('facility', 'isRealEstate'));
    }

    /**
     * حفظ إعدادات المنشأة
     */
    public function updateSettings(Request $request)
    {
        $facility = Auth::user()->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $preferences = $request->validate([
            'notification_email' => 'nullable|email',
            'auto_approve_bookings' => 'boolean',
            'booking_advance_days' => 'nullable|integer|min:1',
            'max_booking_duration' => 'nullable|integer|min:1',
        ]);

        $facility->update($preferences);

        return redirect()->back()->with('success', __('تم تحديث الإعدادات بنجاح'));
    }

    /**
     * صفحة الملف التعريفي للمنشأة
     */
    public function profile()
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return redirect()->route('facility.create');
        }
        return view('facility.profile', compact('facility'));
    }

    /**
     * تحديث الملف التعريفي للمنشأة (حقول أساسية فقط مؤقتا)
     */
    public function updateProfile(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $request->validate(\App\Support\Translations::rules(['name']) + [
            'name' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|url|max:255',
            'tax_number' => 'nullable|string|max:30',
            'established_year' => 'nullable|integer|min:1900|max:' . date('Y'),
            'commercial_register_number' => 'nullable|string|max:30',
            'contractor_classification' => 'nullable|string|max:100',
            'iban' => 'nullable|string|max:34',
            'qualification_commercial_register' => 'nullable|file|max:8192|mimes:pdf,jpg,jpeg,png',
        ]);

        $profile = $request->only(['name','description','address','phone','email','website','tax_number','established_year','commercial_register_number','contractor_classification','iban']);
        if ($request->has('translations')) {
            $profile['name'] = collect($request->input('translations'))->pluck('name')->filter()->first() ?? $facility->name;
        }
        $facility->update($profile);
        \App\Support\Translations::sync($facility, $request->input('translations'), ['name']);

        $settings = (array) ($facility->customization_settings ?? []);
        $qdocs = (array) ($settings['qualification_docs'] ?? []);

        if ($request->hasFile('qualification_commercial_register')) {
            $file = $request->file('qualification_commercial_register');
            $path = $file->store('facilities/qualification/' . $facility->id, 'public');
            $qdocs['commercial_register'] = [
                'disk' => 'public',
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size_bytes' => $file->getSize(),
                'uploaded_at' => now()->toISOString(),
            ];

            FacilityDocument::updateOrCreate(
                [
                    'facility_id' => $facility->id,
                    'type' => 'commercial_register',
                    'status' => 'active',
                ],
                [
                    'disk' => 'public',
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size_bytes' => $file->getSize(),
                ]
            );
        }

        $settings['qualification_docs'] = $qdocs;
        $facility->customization_settings = $settings;
        $facility->save();

        return redirect()->route('facility.profile')->with('success', __('تم تحديث الملف التعريفي'));
    }

    /**
     * صفحة الإشعارات والتواصل
     */
    public function notifications()
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return redirect()->route('facility.create');
        }
        $notifications = Auth::user()->notifications()->latest()->paginate(20);
        return view('facility.notifications', compact('facility','notifications'));
    }

    /**
     * تعليم الإشعارات كمقروءة
     */
    public function markNotificationsRead(Request $request)
    {
        Auth::user()->unreadNotifications->markAsRead();
        return redirect()->route('facility.notifications')->with('success', __('تم تعليم الإشعارات كمقروءة'));
    }

    /**
     * تغيير كلمة المرور
     */
    public function changePassword()
    {
        return view('facility.change-password');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = Auth::user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => __('كلمة المرور الحالية غير صحيحة')]);
        }

        $user->update([
            'password' => Hash::make($request->password),
            'password_changed_at' => now(),
        ]);

        return back()->with('success', __('تم تغيير كلمة المرور بنجاح'));
    }

    /**
     * نظرة عامة على مجموعة المنشآت التابعة للمستخدم
     */
    public function group()
    {
        $facilities = Auth::user()->facilities()->with('facilityCategory')->get();

        $rows = $facilities->map(function ($facility) {
            $contracts = Contract::where('facility_id', $facility->id);
            return [
                'facility' => $facility,
                'products' => Product::where('facility_id', $facility->id)->count(),
                'contracts' => (clone $contracts)->count(),
                'active_contracts' => (clone $contracts)->where('status', 'active')->count(),
                'execution_requests' => ExecutionRequest::where('facility_id', $facility->id)->count(),
                'open_maintenance' => MaintenanceRequest::where('facility_id', $facility->id)
                    ->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'invoices_total' => Invoice::where('facility_id', $facility->id)->where('invoice_type', '!=', 'purchase')->sum('amount'),
                'invoices_paid' => \App\Services\FinancialStatsService::arPayments($facility)->where('status', 'confirmed')->sum('amount'),
            ];
        });

        $totals = [
            'facilities' => $facilities->count(),
            'products' => $rows->sum('products'),
            'contracts' => $rows->sum('contracts'),
            'active_contracts' => $rows->sum('active_contracts'),
            'execution_requests' => $rows->sum('execution_requests'),
            'open_maintenance' => $rows->sum('open_maintenance'),
            'invoices_total' => $rows->sum('invoices_total'),
            'invoices_paid' => $rows->sum('invoices_paid'),
        ];

        return view('facility.group', compact('rows', 'totals'));
    }

    /**
     * مركز التقارير
     */
    public function reports()
    {
        $category = Auth::user()->facilities()->first()?->facilityCategory;
        $isRealEstate = $category?->isRealEstate() ?? true;
        $isContracting = $category?->isContracting() ?? true;
        if (!$isRealEstate && !$isContracting) {
            $isRealEstate = $isContracting = true;
        }

        return view('facility.reports.index', compact('isRealEstate', 'isContracting'));
    }

    public function bookingReports()
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        $bookings = $facility->bookings()->with(['product.translations', 'user'])->latest()->paginate(15);

        $stats = [
            'total' => $facility->bookings()->count(),
            'pending' => $facility->bookings()->where('status', 'pending')->count(),
            'confirmed' => $facility->bookings()->where('is_confirmed', true)->count(),
            'revenue' => $facility->bookings()->where('is_paid', true)->sum('total_amount'),
        ];

        return view('facility.reports.bookings', compact('bookings', 'stats'));
    }

    public function productReports()
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        $products = $facility->products()->with('translations')
            ->withCount('bookings')
            ->latest()->paginate(15);

        $stats = [
            'total' => $facility->products()->count(),
            'active' => $facility->products()->where('is_active', true)->count(),
        ];

        return view('facility.reports.products', compact('products', 'stats'));
    }

    public function revenueReports()
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        $monthly = \App\Services\FinancialStatsService::arPayments($facility)
            ->where('status', 'confirmed')
            ->selectRaw('YEAR(payment_date) as y, MONTH(payment_date) as m, COUNT(*) as cnt, SUM(amount) as total')
            ->groupBy('y', 'm')
            ->orderByDesc('y')->orderByDesc('m')
            ->limit(12)
            ->get();

        return view('facility.reports.revenue', [
            'total' => Contract::where('facility_id', $facility->id)->sum('total_amount'),
            'invoicesTotal' => Invoice::where('facility_id', $facility->id)->where('invoice_type', '!=', 'purchase')->sum('amount'),
            'paymentsTotal' => \App\Services\FinancialStatsService::arPayments($facility)->where('status', 'confirmed')->sum('amount'),
            'monthly' => $monthly,
        ]);
    }

    /** Ctrl+K: records of the company the user may open (see GlobalSearchService). */
    public function globalSearch(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return response()->json(['results' => []]);
        }

        return response()->json(['results' => app(\App\Services\GlobalSearchService::class)->search(Auth::user(), $facility->id, (string) $request->get('q', ''))]);
    }
}
