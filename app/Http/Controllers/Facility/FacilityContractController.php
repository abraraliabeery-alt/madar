<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\CommissionParty;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\ContractService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class FacilityContractController extends Controller
{
    protected $contractService;

    public function __construct(ContractService $contractService)
    {
        $this->contractService = $contractService;
    }

    /**
     * عرض قائمة العقود
     */
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $query = \App\Support\FacilityAccess::scopeProjects($facility->contracts(), 'contracts.product_id')->with(['product', 'offer', 'user', 'owner', 'tenant', 'facilityClient'])
            // rent contracts count their instalments from the rent invoices they actually have
            ->withCount(['invoices as rent_invoices_count' => fn ($q) => $q->where('invoice_type', 'rent')->where('status', '!=', 'cancelled'),
                'invoices as rent_paid_count' => fn ($q) => $q->where('invoice_type', 'rent')->where('status', 'paid')]);

        // فلترة حسب النوع
        if ($request->filled('type')) {
            $query->where('contract_type', $request->type);
        }

        // فلترة حسب الحالة
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // البحث
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('contract_number', 'like', "%{$search}%")
                  ->orWhereHas('user', function($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('owner', function($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $cfFields = \App\Support\CustomFields::fields('contract', $facility->id);
        \App\Support\CustomFields::applyFilters($query, 'contract', $cfFields, (array) $request->input('cff'));

        $contracts = $query->paginate(15);
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = \App\Support\CustomFields::valuesForMany('contract', $contracts->pluck('id'), $facility->id);

        return view('facility.contracts.index', compact('contracts', 'cfFields', 'cfColumns', 'cfValues'));
    }

    /**
     * عرض نموذج إنشاء عقد
     */
    public function create(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $lead = $request->filled('lead_id') ? $facility->leads()->find($request->lead_id) : null;

        // A contractor signs for a project: only top projects are listed (a tree of thousands of units stays out)
        $products = $this->contractProducts($facility, old('product_id', $request->input('product_id', $lead->product_id ?? null)));
        $offers = $facility->offers()->active()->valid()->with('product')->get();
        $facilityUsers = $facility->users()->orderBy('name')->get();
        $users = $facilityUsers;
        $owners = $facilityUsers;
        $tenants = $facility->tenants()->with('translations')->where('is_active', true)->get();
        $propertyOwners = $facility->owners()->where('is_active', true)->orderBy('name')->get();
        $isContractor = $facility->isContractor();

        $contractTypes = $isContractor
            ? ['execution' => __('عقد تنفيذ/مقاولات'), 'sale' => __('بيع'), 'rent' => __('إيجار')]
            : ['sale' => __('بيع'), 'rent' => __('إيجار')];

        $acceptedBids = $isContractor
            ? \App\Models\ExecutionBid::where('status', 'accepted')
                ->whereHas('request', fn ($q) => $q->where('facility_id', $facility->id))
                ->with('request.translations')
                ->get()
            : collect();

        $clients = \App\Support\FacilityClients::options($facility);

        return view('facility.contracts.create', compact('products', 'offers', 'users', 'owners', 'tenants', 'propertyOwners', 'contractTypes', 'lead', 'isContractor', 'acceptedBids', 'clients'));
    }

    /**
     * حفظ عقد جديد
     */
    public function store(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        // Rent with no owner chosen: the unit's recorded owner, else the company itself (its own unit)
        if ($request->input('contract_type') === 'rent' && !$request->filled('owner_id') && !$request->filled('property_owner_id')
            && ($unit = \App\Models\Product::where('facility_id', $facility->id)->find($request->input('product_id')))) {
            if ($unit->owner_id) {
                $request->merge(['property_owner_id' => $unit->owner_id]);
            } else {
                $request->merge(['owner_id' => $unit->owner_user_id ?: ($facility->owner_user_id ?: Auth::id())]);
            }
        }

        $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('facility_id', $facility->id)],
            'offer_id' => 'nullable|exists:offers,id',
            'user_id' => 'nullable|required_without_all:tenant_id,client_id,client_name|exists:users,id',
            'client_id' => ['nullable', Rule::requiredIf(fn () => $request->input('contract_type') === 'execution' && !$request->filled('user_id') && !$request->filled('tenant_id') && !$request->filled('client_name')), Rule::exists('clients', 'id')->where('facility_id', $facility->id)],
            'client_name' => 'nullable|string|max:255',
            'client_phone' => 'nullable|string|max:30',
            'tenant_id' => ['nullable', 'required_without_all:user_id,client_id,client_name', Rule::exists('tenants', 'id')->where('facility_id', $facility->id)],
            'owner_id' => ['nullable', Rule::requiredIf(fn () => $request->input('contract_type') === 'rent' && !$request->filled('property_owner_id')), 'exists:users,id'],
            'property_owner_id' => ['nullable', Rule::requiredIf(fn () => $request->input('contract_type') === 'rent' && !$request->filled('owner_id')), Rule::exists('owners', 'id')->where('facility_id', $facility->id)],
            'lead_id' => ['nullable', Rule::exists('leads', 'id')->where('facility_id', $facility->id)],
            'contract_type' => 'required|in:sale,rent,execution',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
            'total_amount' => 'required|numeric|min:0',
            'deposit_amount' => 'nullable|numeric|min:0',
            'advance_rate' => 'nullable|numeric|min:0|max:100',
            'advance_cap' => 'nullable|numeric|min:0',
            'advance_recovery_rate' => 'nullable|numeric|min:0|max:100',
            'commission_rate' => 'nullable|numeric|min:0|max:1',
            'terms_conditions' => 'nullable|string',
            'payment_frequency' => 'nullable|in:monthly,quarterly,yearly,custom',
            'total_installments' => 'nullable|integer|min:1',
            'late_fee_rate' => 'nullable|numeric|min:0|max:1',
            'early_payment_discount' => 'nullable|numeric|min:0',
            'contract_duration_months' => 'nullable|integer|min:1',
            'renewal_terms' => 'nullable|string',
            'termination_terms' => 'nullable|string',
            'terms_conditions_ar' => 'nullable|string',
        ] + \App\Support\Translations::rules(['content'], false) + [
            'accepted_bid_id' => 'nullable|exists:execution_bids,id',
        ]);
        \App\Support\CustomFields::validate($request, 'contract', $facility->id);
        if ($blocked = \App\Support\DevelopmentUnits::contractBlockReason((int) $request->input('product_id'), $request->input('contract_type'))) {
            return back()->withErrors(['product_id' => $blocked])->withInput();
        }

        $data = $request->except(['cf', 'translations']);
        $this->applyAdvanceTerms($data);
        $data['facility_id'] = $facility->id;
        $data['created_by'] = Auth::id();
        if (in_array($data['contract_type'], ['execution', 'sale'], true) && empty($data['owner_id']) && empty($data['property_owner_id'])) {
            // The company itself is the contractor, or the seller of its own property
            $data['owner_id'] = $facility->owner_user_id ?: Auth::id();
        }

        // قيم افتراضية للأعمدة غير القابلة لـ NULL عند ترك الحقول فارغة
        foreach (['status' => 'draft', 'is_active' => 1, 'is_verified' => 0,
                  'total_installments' => 1, 'paid_installments' => 0,
                  'late_fee_rate' => 0, 'late_fee_amount' => 0, 'early_payment_discount' => 0] as $key => $default) {
            if (!$request->filled($key)) {
                $data[$key] = $default;
            }
        }

        // ربط العقد بالعرض المرسى من طلب التنفيذ
        $data['execution_bid_id'] = $data['accepted_bid_id'] ?? null;
        unset($data['accepted_bid_id']);

        $contract = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request) {
            $contract = $this->contractService->createContract($data);
            \App\Support\CustomFields::save($contract, $request->input('cf'));

            return $contract;
        });

        $client = \App\Models\Client::syncFromContract($contract);
        if ($client && (int) $contract->client_id !== $client->id) {
            $contract->forceFill([
                'client_id' => $client->id,
                'client_name' => $contract->client_name ?: $client->name,
                'client_phone' => $contract->client_phone ?: $client->phone,
            ])->saveQuietly();
        }

        if ($contract->lead_id) {
            $facility->leads()->whereKey($contract->lead_id)->update(['stage' => \App\Models\Lead::STAGE_WON]);
        }

        // حفظ الترجمات
        if ($request->has('translations')) {
            \App\Support\Translations::sync($contract, $request->input('translations'), ['content'], ['title' => __('الشروط والأحكام')]);
            $byLocale = collect($request->input('translations'))->pluck('content', 'locale');
            $contract->forceFill(array_filter(['terms_conditions' => $byLocale['en'] ?? null], 'filled'))->saveQuietly(); // the Arabic text lives in contract_translations (no terms_conditions_ar column)
        } elseif ($request->filled('terms_conditions_ar')) {
            $contract->translations()->updateOrCreate(
                ['locale' => 'ar'],
                ['title' => 'الشروط والأحكام', 'content' => $request->terms_conditions_ar]
            );
        }

        return redirect()->route('facility.contracts.index')
            ->with('success', __('تم إنشاء العقد بنجاح'));
    }

    /**
     * عرض تفاصيل العقد
     */
    public function show(Contract $contract)
    {
        $this->authorize('view', $contract);
        
        $contract->load([
            'product', 
            'offer', 
            'user', 
            'owner', 
            'invoices', 
            'payments',
            'accountingEntries',
            'translations',
            'executionBid.request.translations',
            'executionBid.executorFacility',
        ]);
        
        return view('facility.contracts.show', compact('contract'));
    }

    /**
     * تجديد العقد: إنشاء عقد جديد (مسودة) بنفس البيانات يبدأ بعد انتهاء العقد الحالي
     */
    public function renew(Contract $contract)
    {
        $this->authorize('update', $contract);

        $oldStart = $contract->start_date;
        $oldEnd = $contract->end_date;
        $newStart = $oldEnd ? $oldEnd->copy()->addDay() : now()->startOfDay();
        $newEnd = ($oldStart && $oldEnd)
            ? $newStart->copy()->addDays($oldStart->diffInDays($oldEnd))
            : ($contract->contract_duration_months ? $newStart->copy()->addMonths($contract->contract_duration_months)->subDay() : null);

        $data = collect($contract->only($contract->getFillable()))
            ->except(['contract_number', 'ejar_contract_number', 'paid_installments', 'next_payment_date', 'is_verified'])
            ->merge([
                'start_date' => $newStart->toDateString(),
                'end_date' => $newEnd?->toDateString(),
                'status' => 'draft',
                'paid_installments' => 0,
                'next_payment_date' => $newStart->toDateString(),
                'is_verified' => 0,
                'created_by' => Auth::id(),
            ])
            ->all();

        try {
            $renewed = $this->contractService->createContract($data);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', __('تعذر تجديد العقد: ') . $e->getMessage());
        }

        return redirect()->route('facility.contracts.show', $renewed)
            ->with('success', __('تم إنشاء عقد التجديد كمسودة، راجعه ثم فعله.'));
    }

    /**
     * حفظ رقم توثيق العقد في شبكة إيجار
     */
    public function updateEjar(Request $request, Contract $contract)
    {
        $this->authorize('update', $contract);

        $data = $request->validate([
            'ejar_contract_number' => ['required', 'string', 'max:100'],
        ]);

        $contract->update(['ejar_contract_number' => trim($data['ejar_contract_number'])]);

        return redirect()->route('facility.contracts.show', $contract)
            ->with('success', __('تم حفظ رقم توثيق إيجار بنجاح'));
    }

    /**
     * عرض البيانات المطلوبة لتوثيق العقد في شبكة إيجار
     */
    public function ejarData(Contract $contract)
    {
        $this->authorize('view', $contract);

        $contract->load(['product.city', 'user', 'tenant.user', 'propertyOwner', 'owner', 'facility']);

        return view('facility.contracts.ejar-data', compact('contract'));
    }

    /** Products a contract may be for: every product, or for a contractor the top projects (plus the one already chosen). */
    private function contractProducts($facility, $keepId)
    {
        return $facility->products()->with('translations')
            ->when($facility->isContractor(), fn ($q) => $q->where(fn ($w) => $w->whereNull('parent_id')->when($keepId, fn ($x) => $x->orWhere('products.id', (int) $keepId))))
            ->get();
    }

    /**
     * عرض نموذج تعديل العقد
     */
    public function edit(Contract $contract)
    {
        $this->authorize('update', $contract);
        
        $facility = Auth::user()->facilities()->first();
        // A contractor signs for a project: only top projects are listed (a tree of thousands of units stays out)
        $products = $this->contractProducts($facility, old('product_id', $contract->product_id));
        $offers = $facility->offers()->active()->valid()->with('product')->get();
        $facilityUsers = $facility->users()->orderBy('name')->get();
        $users = $facilityUsers;
        $owners = $facilityUsers;
        $tenants = $facility->tenants()->with('translations')->where('is_active', true)->get();
        $propertyOwners = $facility->owners()->where('is_active', true)->orderBy('name')->get();
        $isContractor = $facility->isContractor();

        $contractTypes = $isContractor
            ? ['execution' => __('عقد تنفيذ/مقاولات'), 'sale' => __('بيع'), 'rent' => __('إيجار')]
            : ['sale' => __('بيع'), 'rent' => __('إيجار')];

        $contract->load('translations');

        $clients = \App\Support\FacilityClients::options($facility);

        return view('facility.contracts.edit', compact('contract', 'products', 'offers', 'users', 'owners', 'tenants', 'propertyOwners', 'contractTypes', 'isContractor', 'clients'));
    }

    /**
     * تحديث العقد
     */
    public function update(Request $request, Contract $contract)
    {
        $this->authorize('update', $contract);

        $request->validate([
            'product_id' => ['required', \Illuminate\Validation\Rule::exists('products', 'id')->where('facility_id', $contract->facility_id)],
            'offer_id' => 'nullable|exists:offers,id',
            'user_id' => 'nullable|required_without_all:tenant_id,client_id,client_name|exists:users,id',
            'client_id' => ['nullable', Rule::requiredIf(fn () => $request->input('contract_type') === 'execution' && !$request->filled('user_id') && !$request->filled('tenant_id') && !$request->filled('client_name')), Rule::exists('clients', 'id')->where('facility_id', $contract->facility_id)],
            'client_name' => 'nullable|string|max:255',
            'client_phone' => 'nullable|string|max:30',
            'owner_id' => ['nullable', Rule::requiredIf(fn () => $request->input('contract_type') === 'rent' && !$request->filled('property_owner_id')), 'exists:users,id'],
            'contract_type' => 'required|in:sale,rent,execution',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
            'total_amount' => 'required|numeric|min:0',
            'deposit_amount' => 'nullable|numeric|min:0',
            'advance_rate' => 'nullable|numeric|min:0|max:100',
            'advance_cap' => 'nullable|numeric|min:0',
            'advance_recovery_rate' => 'nullable|numeric|min:0|max:100',
            'commission_rate' => 'nullable|numeric|min:0|max:1',
            'status' => 'nullable|in:draft,active,completed,cancelled',
            'terms_conditions' => 'nullable|string',
            'terms_conditions_ar' => 'nullable|string',
        ] + \App\Support\Translations::rules(['content'], false));
        \App\Support\CustomFields::validate($request, 'contract', $contract->facility_id);
        if ((int) $request->input('product_id') !== (int) $contract->product_id || $request->input('contract_type') !== $contract->contract_type) {
            if ($blocked = \App\Support\DevelopmentUnits::contractBlockReason((int) $request->input('product_id'), $request->input('contract_type'))) {
                return back()->withErrors(['product_id' => $blocked])->withInput();
            }
        }

        // status changes go through the service so accounting stays consistent
        if (!$request->filled('owner_id')) {
            $request->merge(['owner_id' => $contract->owner_id]);
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($contract, $request) {
            $data = $request->except(['status', 'contract_number', 'facility_id', 'created_by', 'cf', 'translations']);
            $this->applyAdvanceTerms($data);
            $contract->update($data);
            $client = \App\Models\Client::syncFromContract($contract->fresh());
            if ($client && (int) $contract->client_id !== $client->id) {
                $contract->forceFill([
                    'client_id' => $client->id,
                    'client_name' => $contract->client_name ?: $client->name,
                    'client_phone' => $contract->client_phone ?: $client->phone,
                ])->saveQuietly();
            }
            app(\App\Services\ContractingService::class)->syncAdvanceDraft($contract->fresh());
            \App\Support\CustomFields::save($contract, $request->input('cf'));
        });

        if ($request->filled('status') && $request->status !== $contract->status) {
            // Cancelling goes through the real cancellation (credit notes for its open invoices), never a bare status flip
            $contract = $request->status === 'cancelled'
                ? $this->contractService->cancelContract($contract, $request->input('reason'))
                : $this->contractService->updateContractStatus($contract, $request->status);
        }
        
        if ($request->has('commission_rate')) {
            $contract->calculateCommission()->save();
        }

        // تحديث الترجمات
        if ($request->has('translations')) {
            \App\Support\Translations::sync($contract, $request->input('translations'), ['content'], ['title' => __('الشروط والأحكام')]);
            $byLocale = collect($request->input('translations'))->pluck('content', 'locale');
            $contract->forceFill(array_filter(['terms_conditions' => $byLocale['en'] ?? null], 'filled'))->saveQuietly(); // the Arabic text lives in contract_translations (no terms_conditions_ar column)
        } elseif ($request->filled('terms_conditions_ar')) {
            $contract->translations()->updateOrCreate(
                ['locale' => 'ar'],
                ['title' => 'الشروط والأحكام', 'content' => $request->terms_conditions_ar]
            );
        }

        return redirect()->route('facility.contracts.index')
            ->with('success', __('تم تحديث العقد بنجاح'));
    }

    /**
     * حذف العقد
     */
    public function destroy(Contract $contract)
    {
        $this->authorize('delete', $contract);
        
        $contract->delete();

        return redirect()->route('facility.contracts.index')
            ->with('success', __('تم حذف العقد بنجاح'));
    }

    /**
     * تحديث حالة العقد
     */
    public function updateStatus(Request $request, Contract $contract)
    {
        $this->authorize('update', $contract);
        
        $request->validate([
            'status' => 'required|in:draft,active,completed,cancelled'
        ]);

        // Cancelling goes through the real cancellation (credit notes for its open invoices), never a bare status flip
        if ($request->status === 'cancelled') {
            return $this->cancel($request, $contract);
        }

        $contract = $this->contractService->updateContractStatus($contract, $request->status);

        return redirect()->back()->with('success', __('تم تحديث حالة العقد بنجاح'));
    }

    /**
     * إلغاء العقد
     */
    public function cancel(Request $request, Contract $contract)
    {
        $this->authorize('update', $contract);
        
        $request->validate([
            'reason' => 'nullable|string'
        ]);

        $contract = $this->contractService->cancelContract($contract, $request->reason);
        $kept = $contract->getRelation('kept_invoices');

        return redirect()->back()->with('success', __('تم إلغاء العقد بنجاح') . ($kept->isNotEmpty()
            ? ' — ' . __('بقيت فواتير عليها دفعات مستلمة ولم تلغ') . ': ' . $kept->implode('، ')
            : ''));
    }

    /**
     * تسجيل دفعة
     */
    public function recordPayment(Request $request, Contract $contract)
    {
        $this->authorize('update', $contract);
        
        $request->validate([
            'invoice_id' => 'nullable|exists:invoices,id',
            'payment_method' => 'required|in:cash,bank_transfer,credit_card,check,online',
            'amount' => 'required|numeric|min:0',
            'payment_date' => 'required|date',
            'reference_number' => 'nullable|string',
            'bank_name' => 'nullable|string',
            'check_number' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        if ($request->filled('invoice_id')) {
            $invoice = $contract->invoices()->whereKey($request->invoice_id)->first();
            if (!$invoice || in_array($invoice->status, ['draft', 'cancelled'], true)) {
                return redirect()->back()->with('error', __('الفاتورة لا تتبع هذا العقد أو ليست مصدرة'));
            }
            if ((float) $request->amount - (float) $invoice->remaining_amount > 0.009) {
                return redirect()->back()->with('error', __('المبلغ أكبر من المتبقي على الفاتورة') . ' (' . number_format((float) $invoice->remaining_amount, 2) . ')');
            }
        }

        $data = $request->only((new \App\Models\Payment)->getFillable());
        $data['contract_id'] = $contract->id;
        $data['facility_id'] = $contract->facility_id;
        $data['created_by'] = Auth::id();

        $payment = $this->contractService->recordPayment($data);

        return redirect()->back()->with('success', __('تم تسجيل الدفعة بنجاح'));
    }

    /**
     * عرض فواتير العقد
     */
    public function invoices(Contract $contract)
    {
        $this->authorize('view', $contract);
        
        $invoices = $contract->invoices()->with(['payments'])->get();

        // No dedicated page: invoices and payments are shown on the contract page
        return redirect()->route('facility.contracts.show', $contract);
    }

    /**
     * عرض مدفوعات العقد
     */
    public function payments(Contract $contract)
    {
        $this->authorize('view', $contract);
        
        $payments = $contract->payments()->with(['invoice'])->get();

        // No dedicated page: invoices and payments are shown on the contract page
        return redirect()->route('facility.contracts.show', $contract);
    }

    /**
     * عرض التقرير المالي للعقد
     */
    public function financialReport(Contract $contract)
    {
        $this->authorize('view', $contract);
        
        $totalPaid = $contract->getTotalPaidAmount();
        $remaining = $contract->getRemainingAmount();
        $isFullyPaid = $contract->isFullyPaid();

        return redirect()->route('facility.contracts.show', $contract);
    }

    /**
     * إضافة وسيط وعمولته للعقد (وساطة عقارية)
     */
    public function storeCommission(Request $request, Contract $contract)
    {
        $this->authorize('update', $contract);

        $request->validate([
            'name' => 'nullable|string|max:255',
            'user_id' => 'nullable|exists:users,id',
            'role' => 'nullable|string|max:100',
            'commission_type' => 'required|in:percentage,fixed',
            'commission_value' => 'required|numeric|min:0',
        ]);

        $data = $request->only(['name', 'user_id', 'role', 'commission_type', 'commission_value']);
        $data['contract_id'] = $contract->id;

        // حساب مبلغ العمولة من قيمة العقد لو كانت نسبة
        if ($data['commission_type'] === 'percentage') {
            $ratio = (float) $data['commission_value']; // مثال: 0.01 = 1%
            // إذا المستخدم أدخل 1 أو 2 أو 3 كنسبة مئوية نحولها إلى 0.01, 0.02, ...
            if ($ratio > 1) {
                $ratio = $ratio / 100;
            }
            $data['calculated_amount'] = round($contract->total_amount * $ratio, 2);
            $data['commission_value'] = $ratio;
        } else {
            // fixed مبلغ ثابت مباشرة
            $data['calculated_amount'] = round($data['commission_value'], 2);
        }

        CommissionParty::create($data);

        return redirect()->back()->with('success', __('تم إضافة وسيط وعمولته بنجاح'));
    }

    /**
     * تحميل العقد
     */
    public function download(Contract $contract)
    {
        $this->authorize('view', $contract);
        
        // هنا يمكن إضافة منطق إنشاء PDF للعقد
        return response()->json([
            'message' => __('سيتم إضافة ميزة تحميل العقد قريبا')
        ]);
    }

    /**
     * عرض إحصائيات العقود
     */
    public function statistics()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $contracts = $facility->contracts();
        
        $stats = [
            'total_contracts' => $contracts->count(),
            'active_contracts' => $contracts->where('status', 'active')->count(),
            'draft_contracts' => $contracts->where('status', 'draft')->count(),
            'completed_contracts' => $contracts->where('status', 'completed')->count(),
            'cancelled_contracts' => $contracts->where('status', 'cancelled')->count(),
            'verified_contracts' => $contracts->where('is_verified', true)->count(),
            'sale_contracts' => $contracts->where('contract_type', 'sale')->count(),
            'rent_contracts' => $contracts->where('contract_type', 'rent')->count(),
            'total_value' => $contracts->sum('total_amount'),
            'monthly_revenue' => $contracts->where('status', 'active')
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('total_amount'),
            'recent_contracts' => $contracts->with(['user', 'product', 'owner'])
                ->latest()
                ->take(10)
                ->get(),
        ];

        // إحصائيات شهرية للرسوم البيانية
        $monthlyData = [];
        for ($i = 1; $i <= 12; $i++) {
            $monthlyData[] = $contracts->whereMonth('created_at', $i)
                ->whereYear('created_at', now()->year)
                ->sum('total_amount');
        }
        $stats['monthly_data'] = $monthlyData;

        return view('facility.contracts.statistics', compact('stats'));
    }

    /**
     * تصدير العقود
     */
    public function export()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        // هنا يمكن إضافة منطق تصدير العقود
        return response()->json([
            'message' => __('سيتم إضافة ميزة تصدير العقود قريبا')
        ]);
    }

    /**
     * Execution contracts: the advance payment is agreed as a % of the contract value under an optional
     * ceiling; the amount (kept in deposit_amount, which drives the advance invoice) follows from them.
     */
    private function applyAdvanceTerms(array &$data): void
    {
        if (($data['contract_type'] ?? null) !== 'execution' || !array_key_exists('advance_rate', $data)) {
            return;
        }
        foreach (['advance_rate', 'advance_cap', 'advance_recovery_rate'] as $k) {
            $data[$k] = filled($data[$k] ?? null) ? $data[$k] : null;
        }
        $data['deposit_amount'] = \App\Models\Contract::advanceFrom((float) ($data['total_amount'] ?? 0), $data['advance_rate'] !== null ? (float) $data['advance_rate'] : null, $data['advance_cap'] !== null ? (float) $data['advance_cap'] : null);
    }
}
