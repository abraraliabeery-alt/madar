<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\CategoryProductLifecycleStage;
use App\Models\ExecutionRequest;
use App\Models\Product;
use App\Models\SiteVisit;
use App\Models\Status;
use App\Models\Statusable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Contracting projects = parent products belonging to the facility.
 * A product's lifecycle_stage_id tracks which stage the project is in.
 * Stage transitions are audited via the polymorphic statusables log.
 */
class FacilityProjectController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function stagesFor(?Product $product)
    {
        if (!$product || !$product->category_id) {
            return collect();
        }
        return CategoryProductLifecycleStage::where('category_id', $product->category_id)
            ->with('translations')
            ->orderBy('order')
            ->get();
    }

    public function index()
    {
        $facility = $this->facility();

        $projects = \App\Support\FacilityAccess::scopeProjects(Product::query())
            ->where('facility_id', $facility->id)
            ->projects()
            ->with(['category.translations', 'lifecycleStage.translations'])
            ->withCount(['children', 'siteVisits'])
            ->latest()
            ->paginate(12);

        $stageCounts = \App\Support\FacilityAccess::scopeProjects(Product::query())
            ->where('facility_id', $facility->id)
            ->projects()
            ->whereNotNull('lifecycle_stage_id')
            ->selectRaw('lifecycle_stage_id, count(*) as c')
            ->groupBy('lifecycle_stage_id')
            ->pluck('c', 'lifecycle_stage_id');

        // Money at a glance per card: signed contract value, collected, and overdue claims.
        $ids = $projects->pluck('id');
        $contracts = \App\Models\Contract::whereIn('product_id', $ids)
            ->where('facility_id', $facility->id)
            ->get(['id', 'product_id', 'total_amount', 'status']);
        $contractProject = $contracts->pluck('product_id', 'id');
        $paid = \App\Models\Payment::whereIn('contract_id', $contractProject->keys())
            ->where('status', 'confirmed')
            ->selectRaw('contract_id, sum(amount) as s')
            ->groupBy('contract_id')
            ->pluck('s', 'contract_id');
        $overdue = \App\Models\Invoice::whereIn('contract_id', $contractProject->keys())
            ->where('remaining_amount', '>', 0)
            ->whereNotIn('status', ['paid', 'cancelled', 'draft'])
            ->where('due_date', '<', now()->toDateString())
            ->selectRaw('contract_id, sum(remaining_amount) as s')
            ->groupBy('contract_id')
            ->pluck('s', 'contract_id');

        // Approved variation orders change what the client owes: the value shown is the revised contract
        $variations = \App\Models\VariationOrder::whereIn('product_id', $ids)->where('status', 'approved')
            ->selectRaw('product_id, sum(amount) s')->groupBy('product_id')->pluck('s', 'product_id');

        $projectMoney = $ids->mapWithKeys(function ($id) use ($contracts, $paid, $overdue, $variations) {
            $mine = $contracts->where('product_id', $id);
            $value = (float) $mine->whereNotIn('status', ['draft', 'cancelled', 'terminated'])->sum('total_amount') + (float) ($variations[$id] ?? 0);
            $collected = (float) $mine->sum(fn ($c) => $paid[$c->id] ?? 0);

            return [$id => [
                'value' => $value,
                'collected' => $collected,
                'collected_pct' => $value > 0 ? min(100, round($collected / $value * 100)) : 0,
                'overdue' => (float) $mine->sum(fn ($c) => $overdue[$c->id] ?? 0),
            ]];
        });

        return view('facility.projects.index', compact('projects', 'stageCounts', 'projectMoney'));
    }

    public function create()
    {
        $facility = $this->facility();
        $categories = $this->projectCategories($facility);
        $cities = \App\Models\City::with('translations')->orderBy('id')->get();
        $neighborhoods = $this->neighborhoods();
        // Earlier projects to start from, with what each holds to copy (BOQ items, programme phases, attributes).
        // A project with nothing to copy is left out.
        $templates = \App\Support\FacilityAccess::scopeProjects(Product::where('facility_id', $facility->id))->projects()
            ->whereDoesntHave('category', fn ($q) => $q->whereNotNull('system_key'))
            ->select('products.*')
            ->selectSub(\App\Models\BoqItem::selectRaw('count(*)')->whereColumn('boq_items.product_id', 'products.id')->whereNull('variation_order_id'), 'boq_count')
            ->selectSub(\App\Models\ProjectPhase::selectRaw('count(*)')->whereColumn('project_phases.product_id', 'products.id'), 'phases_count')
            ->withCount('attributes')
            ->with('translations')->latest('id')->limit(200)->get()
            ->filter(fn ($p) => $p->boq_count + $p->phases_count + $p->attributes_count > 0)->values();

        return view('facility.projects.create', compact('facility', 'categories', 'cities', 'neighborhoods', 'templates'));
    }

    private function neighborhoods()
    {
        return \Illuminate\Support\Facades\DB::table('neighborhoods')->where('is_active', true)->orderBy('name')->get(['id', 'city_id', 'name']);
    }

    /**
     * Categories a project can take: the contracting category and its branches, not property types
     * (villa, flat, chalet…). Any category this facility's projects already use stays; with no contracting tree, all of them.
     */
    private function projectCategories($facility, ?int $keepId = null)
    {
        $categories = \App\Models\Category::query()
            ->whereHas('productLifecycleStages')
            ->with('translations')
            ->orderBy('sort_order')
            ->get();
        $roots = $categories->whereNull('parent_id')->filter(fn ($c) => $categories->contains('parent_id', $c->id))->pluck('id');
        if ($roots->isEmpty()) {
            return $categories;
        }
        $used = Product::where('facility_id', $facility->id)->projects()->whereNotNull('category_id')->distinct()->pluck('category_id')->push($keepId);

        return $categories->filter(fn ($c) => $roots->contains($c->id) || $roots->contains($c->parent_id) || $used->contains($c->id))->values();
    }

    /** Rules shared by create and edit; the Arabic name is required, and every added language needs its name. */
    private function projectRules($facility): array
    {
        return array_merge(\App\Support\Translations::rules(['title', 'description']), [
            'translations' => ['required', 'array', function ($attribute, $value, $fail) {
                $rows = collect($value)->filter(fn ($r) => is_array($r));
                $ar = $rows->first(fn ($r) => ($r['locale'] ?? null) === 'ar');
                if (!$ar || trim((string) ($ar['title'] ?? '')) === '') {
                    return $fail(__('اكتب اسم المشروع بالعربي'));
                }
                foreach ($rows as $r) {
                    if (trim((string) ($r['locale'] ?? '')) !== '' && trim((string) ($r['title'] ?? '')) === '') {
                        return $fail(__('اكتب اسم المشروع للغة المختارة، أو احذف هذه اللغة'));
                    }
                }
            }],
            'category_id' => 'required|exists:categories,id',
            'city_id' => 'required|exists:cities,id',
            'neighborhood_id' => ['nullable', \Illuminate\Validation\Rule::exists('neighborhoods', 'id')->where('city_id', request('city_id'))],
            'address' => 'nullable|string|max:500',
            'start_date' => 'nullable|date',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'google_maps_url' => 'nullable|url|max:500',
            'main_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove_image' => 'nullable|boolean',
            'features' => 'nullable|array',
            'features.*' => 'integer|exists:features,id',
            'attributes' => 'nullable|array',
            'attributes.*.attribute_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('attributes', 'id')->where(fn ($q) => $q->where('entity_type', 'product')->where(fn ($w) => $w->whereNull('facility_id')->orWhere('facility_id', $facility->id)))],
            'attributes.*.value' => 'nullable|string|max:2000',
        ]);
    }

    private function projectMessages(): array
    {
        return [
            'translations.required' => __('اكتب اسم المشروع بالعربي'),
            'translations.*.locale.distinct' => __('هذه اللغة مضافة مرتين'),
            'neighborhood_id.exists' => __('الحي المختار ليس في هذه المدينة'),
            'latitude.required_with' => __('حدد الموقع على الخريطة'),
            'longitude.required_with' => __('حدد الموقع على الخريطة'),
            'google_maps_url.url' => __('رابط الخرائط غير صحيح، انسخه كاملا من خرائط جوجل'),
            'main_image.image' => __('الصورة لازم تكون JPG أو PNG أو WEBP'),
            'main_image.mimes' => __('الصورة لازم تكون JPG أو PNG أو WEBP'),
            'main_image.max' => __('حجم الصورة أكبر من 5 ميجا'),
        ];
    }

    /** Required category fields left empty: one message per field, in the field's own name. */
    private function assertRequiredAttributes(Request $request, $facility, ?Product $project = null): void
    {
        $levelId = $project ? $project->level_id : \App\Support\NodeLevels::projectLevel($facility->id)?->id;
        \App\Support\NodeFields::assertRequired((array) $request->input('attributes', []), $facility->id, $request->integer('category_id') ?: null, $levelId);
    }

    /** Location, image, features and category fields; the same on create and edit. */
    private function saveProjectExtras(Product $project, Request $request, array $data): void
    {
        $project->update([
            'neighborhood_id' => $data['neighborhood_id'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'google_maps_url' => $data['google_maps_url'] ?? null,
        ]);

        if ($request->hasFile('main_image')) {
            $old = $project->main_image;
            $project->update(['main_image' => $request->file('main_image')->store('uploads/products/images', 'public')]);
            if ($old) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($old);
            }
        } elseif ($request->boolean('remove_image') && $project->main_image) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($project->main_image);
            $project->update(['main_image' => null]);
        }

        $project->features()->sync(collect($data['features'] ?? [])->map(fn ($id) => (int) $id)->unique()->values()->all());

        \App\Support\ProductAttributes::setFromRows($project, $data['attributes'] ?? []);
    }

    public function edit(Product $project)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);
        $project->load('translations', 'features:id');
        $categories = $this->projectCategories($facility, $project->category_id);
        $cities = \App\Models\City::with('translations')->orderBy('id')->get();
        $neighborhoods = $this->neighborhoods();
        $items = \App\Support\Translations::items($project, ['title', 'description']);

        return view('facility.projects.edit', compact('facility', 'project', 'categories', 'cities', 'neighborhoods', 'items'));
    }

    public function update(Request $request, Product $project)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);
        $data = $request->validate($this->projectRules($facility), $this->projectMessages());
        $this->assertRequiredAttributes($request, $facility, $project);

        DB::transaction(function () use ($project, $data, $request) {
            $project->update([
                'category_id' => $data['category_id'],
                'city_id' => $data['city_id'],
                'address' => $data['address'] ?? null,
                'available_from' => $data['start_date'] ?? null,
            ]);
            \App\Support\Translations::syncFromRequest($project, $request, ['title', 'description']);
            $this->saveProjectExtras($project, $request, $data);
        });

        return redirect()->route('facility.projects.show', $project)->with('success', __('تم حفظ تعديلات المشروع'));
    }

    /** A short Arabic description of the project from the form's fields, written by the AI. */
    public function generateDescription(Request $request)
    {
        $this->facility();
        $data = $request->validate([
            'title' => 'nullable|string|max:200',
            'category' => 'nullable|string|max:200',
            'city' => 'nullable|string|max:200',
            'neighborhood' => 'nullable|string|max:200',
            'address' => 'nullable|string|max:500',
            'start_date' => 'nullable|string|max:20',
            'attributes' => 'nullable|array|max:100',
            'features' => 'nullable|array|max:100',
        ]);
        if (blank($data['title'] ?? null)) {
            return response()->json(['success' => false, 'message' => __('اكتب اسم المشروع أولا')], 422);
        }
        try {
            $description = app(\App\Services\AI\ProductAiService::class)->generateProjectDescription($data);

            return response()->json(['success' => true, 'description' => $description]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => __('تعذر كتابة الوصف الآن، حاول بعد قليل')], 500);
        }
    }

    public function store(\Illuminate\Http\Request $request)
    {
        $facility = $this->facility();

        $data = $request->validate(array_merge($this->projectRules($facility), [
            'template_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('products', 'id')->where('facility_id', $facility->id)->where(fn ($q) => \App\Models\Product::constrainToProjects($q))],
            'template_quantities' => 'nullable|boolean',
        ]), $this->projectMessages());
        $this->assertRequiredAttributes($request, $facility);
        $data['title'] = collect($data['translations'])->firstWhere('locale', 'ar')['title'] ?? null;
        $template = !empty($data['template_id']) ? \App\Support\FacilityAccess::scopeProjects(Product::where('facility_id', $facility->id))->find($data['template_id']) : null;
        abort_if(!empty($data['template_id']) && !$template, 404);
        $copied = null;

        $stage = \App\Models\CategoryProductLifecycleStage::where('category_id', $data['category_id'])
            ->orderBy('order')->first();

        $product = DB::transaction(function () use ($data, $facility, $stage, $template, $request, &$copied) {
            $product = Product::create([
                'facility_id' => $facility->id,
                'category_id' => $data['category_id'],
                'city_id' => $data['city_id'],
                'address' => $data['address'] ?? null,
                'available_from' => $data['start_date'] ?? null,
                'lifecycle_stage_id' => $stage?->id,
                'stage_entered_at' => now(),
                // A new project takes the company's project level (its name is the company's own)
                'level_id' => \App\Support\NodeLevels::projectLevel($facility->id)?->id,
            ]);

            \App\Support\Translations::syncFromRequest($product, $request, ['title', 'description']);

            if (\App\Support\FacilityAccess::projectScoped(Auth::user())) {
                DB::table('product_user_relations')->insert(['product_id' => $product->id, 'user_id' => Auth::id(), 'relation_type' => \App\Support\FacilityAccess::PROJECT_MEMBER, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($template) {
                $copied = app(\App\Services\ProjectTemplateService::class)->copy($template, $product, $request->boolean('template_quantities'), $data['start_date'] ?? null);
            }
            // After the copy, so values typed in the form win over the copied ones
            $this->saveProjectExtras($product, $request, $data);

            return $product;
        });

        return redirect()->route('facility.projects.show', $product)
            ->with('success', __('تم إنشاء المشروع') . ($copied ? ' — ' . __('نسخ من المشروع السابق') . ': ' . $copied['boq'] . ' ' . __('بند') . '، ' . $copied['phases'] . ' ' . __('مرحلة') . '، ' . $copied['attributes'] . ' ' . __('خاصية') : ''));
    }

    public function report()
    {
        $facility = $this->facility();

        $projects = \App\Support\FacilityAccess::scopeProjects(Product::where('facility_id', $facility->id))
            ->projects()
            ->with('lifecycleStage.translations')
            ->get();

        $overdue = $projects->filter->isStageOverdue();

        $repStats = SiteVisit::where('site_visits.facility_id', $facility->id)
            ->join('users', 'users.id', '=', 'site_visits.user_id')
            ->selectRaw('users.name, count(*) as total, sum(site_visits.status = "completed") as done, avg(timestampdiff(minute, check_in_at, check_out_at)) as avg_minutes')
            ->groupBy('users.id', 'users.name')
            ->get();

        $transitions = Statusable::where('statusable_type', Product::class)
            ->whereIn('statusable_id', $projects->pluck('id'))
            ->count();

        $spendPerProject = \App\Models\PurchaseOrder::where('purchase_orders.facility_id', $facility->id)
            ->whereNotIn('purchase_orders.status', ['draft', 'cancelled'])
            ->leftJoin('product_translations', function ($j) {
                $j->on('product_translations.product_id', '=', 'purchase_orders.product_id')
                    ->where('product_translations.locale', app()->getLocale());
            })
            ->selectRaw('purchase_orders.product_id, coalesce(product_translations.title, concat("مشروع #", purchase_orders.product_id)) as title, count(*) as orders, sum(purchase_orders.total) as total, sum(purchase_orders.status = "paid") as paid_orders')
            ->groupBy('purchase_orders.product_id', 'product_translations.title')
            ->get();

        $signedContracts = \App\Models\Contract::where('facility_id', $facility->id)
            ->whereNotIn('status', ['draft', 'cancelled', 'terminated'])
            ->selectRaw('product_id, SUM(total_amount) as signed_amount')
            ->groupBy('product_id');
        $profitability = \App\Support\FacilityAccess::scopeProjects(Product::query(), 'products.id')
            ->where('products.facility_id', $facility->id)
            ->joinSub($signedContracts, 'signed', 'signed.product_id', '=', 'products.id')
            ->select(['products.id', 'signed.signed_amount'])
            ->with('translations')
            ->withSum(['variationOrders as approved_changes' => fn ($q) => $q->where('facility_id', $facility->id)->where('status', 'approved')], 'amount')
            ->addSelect(['spend' => \App\Models\PurchaseOrder::selectRaw('COALESCE(SUM(subtotal), 0)')
                ->whereColumn('product_id', 'products.id')
                ->where('facility_id', $facility->id)
                ->whereNotIn('status', ['draft', 'cancelled'])])
            ->orderBy('products.id')
            ->get();

        // Receivables aging (AR = non-purchase invoices)
        $aging = \App\Models\Invoice::where('facility_id', $facility->id)
            ->where('invoice_type', '!=', 'purchase')
            ->where('remaining_amount', '>', 0)
            ->where('status', '!=', 'cancelled')
            ->selectRaw("
                sum(case when due_date >= CURDATE() then remaining_amount else 0 end) as current,
                sum(case when due_date < CURDATE() and due_date >= DATE_SUB(CURDATE(), interval 30 day) then remaining_amount else 0 end) as d30,
                sum(case when due_date < DATE_SUB(CURDATE(), interval 30 day) and due_date >= DATE_SUB(CURDATE(), interval 60 day) then remaining_amount else 0 end) as d60,
                sum(case when due_date < DATE_SUB(CURDATE(), interval 60 day) then remaining_amount else 0 end) as d90
            ")->first();

        $spendPerSupplier = \App\Models\PurchaseOrder::where('purchase_orders.facility_id', $facility->id)
            ->whereNotIn('purchase_orders.status', ['draft', 'cancelled'])
            ->join('facilities', 'facilities.id', '=', 'purchase_orders.supplier_facility_id')
            ->selectRaw('facilities.name, count(*) as orders, sum(purchase_orders.total) as total')
            ->groupBy('facilities.id', 'facilities.name')
            ->orderByDesc('total')
            ->get();

        return view('facility.projects.report', compact('projects', 'overdue', 'repStats', 'transitions', 'spendPerProject', 'spendPerSupplier', 'profitability', 'aging'));
    }

    public function show(Product $project)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);

        $project->load([
            'category.translations',
            'lifecycleStage.translations',
            'translations',
            'children.lifecycleStage.translations',
            'city',
            'neighborhood',
            'statusHistory.status',
            'statusHistory.user',
            'contracts',
            'approvals.requester',
            'approvals.decider',
        ]);

        $stages = $this->stagesFor($project);

        $visits = SiteVisit::where('product_id', $project->id)
            ->with('user')
            ->latest('planned_at')
            ->limit(10)
            ->get();

        $executionRequests = ExecutionRequest::where('product_id', $project->id)
            ->with('translations')
            ->withCount('bids')
            ->latest()
            ->get();

        $currentIndex = $stages->search(fn ($s) => $s->id === $project->lifecycle_stage_id);
        $nextStage = $currentIndex !== false ? $stages->get($currentIndex + 1) : $stages->first();

        $facilityUsers = $facility->staff()->get();

        // Dynamic per-stage fields — the flexible engine: required fields for
        // the NEXT stage render in the advance form, and previously stored
        // values display on the page.
        $nextStageFields = $nextStage
            ? \App\Models\StageAttribute::where('stage_key', $nextStage->key)->with('translations')->orderBy('order')->get()
            : collect();
        $stageData = (array) ($project->additional_info['stages'] ?? []);

        $purchaseOrders = \App\Models\PurchaseOrder::where('product_id', $project->id)
            ->with(['translations', 'supplier'])
            ->latest()
            ->get();
        $projectCost = [
            'committed' => $purchaseOrders->whereNotIn('status', ['draft', 'cancelled'])->sum('total'),
            // Cost to the project excludes VAT: input VAT is recovered from the tax authority
            'committed_net' => $purchaseOrders->whereNotIn('status', ['draft', 'cancelled'])->sum('subtotal'),
            'invoiced' => $purchaseOrders->whereIn('status', ['invoiced', 'completed', 'paid'])->sum('total'),
            'paid' => $purchaseOrders->where('status', 'paid')->sum('total'),
        ];

        $profitability = $this->profitability($project, $facility, $projectCost);

        $siteTeam = \App\Models\Employee::where('facility_id', $facility->id)
            ->where('product_id', $project->id)
            ->where('status', '!=', 'terminated')
            ->with('translations')
            ->get();
        $todayAttendance = \App\Models\EmployeeAttendance::where('product_id', $project->id)
            ->whereDate('date', today())
            ->where('status', 'present')
            ->count();

        $projectTasks = \App\Models\Task::where('product_id', $project->id)
            ->with(['translations', 'users'])
            ->orderByRaw("FIELD(status, 'open', 'assigned', 'in_progress', 'done', 'cancelled')")
            ->orderBy('deadline')
            ->get();

        // The project's team: members of "assigned projects only" roles see the projects they are on
        $teamMembers = \App\Models\User::whereIn('id', DB::table('product_user_relations')->where('product_id', $project->id)
            ->where('relation_type', \App\Support\FacilityAccess::PROJECT_MEMBER)->pluck('user_id'))->orderBy('name')->get(['id', 'name', 'email']);
        $scopedRoleUsers = DB::table('user_facility_role')->join('roles', 'roles.id', '=', 'user_facility_role.role_id')
            ->where('roles.facility_id', $facility->id)->where('roles.project_scope', 'assigned')->pluck('user_facility_role.user_id')->flip();

        return view('facility.projects.show', compact(
            'project', 'stages', 'visits', 'executionRequests', 'nextStage', 'facilityUsers',
            'nextStageFields', 'stageData', 'purchaseOrders', 'projectCost', 'profitability', 'projectTasks', 'siteTeam', 'todayAttendance',
            'teamMembers', 'scopedRoleUsers'
        ));
    }

    /**
     * The owner's money view of one project: what we signed for, billed, collected,
     * what it costs us, and the margin left. Draft/cancelled items are not counted.
     */
    /**
     * WIP + retention report: per project — contract value, certified progress,
     * retention held/released/outstanding, cost to date and earned margin.
     */
    public function financialReport()
    {
        $facility = $this->facility();

        $projects = \App\Support\FacilityAccess::scopeProjects(Product::query())
            ->where('facility_id', $facility->id)
            ->projects()
            ->with(['translations', 'contracts'])
            ->orderBy('id')
            ->get();

        // Every figure is fetched once for all projects (grouped by project) instead of ~9 queries
        // per project, and labour is counted in SQL instead of loading every attendance row.
        $ids = $projects->pluck('id')->all();
        $by = fn ($q) => $ids ? $q->whereIn('product_id', $ids) : $q->whereRaw('1 = 0');
        $PC = \App\Models\PaymentCertificate::class;

        $clientAgg = $by($PC::query()->toBase())->where('party', 'client')->where('status', 'approved')
            ->selectRaw("product_id,
                MAX(CASE WHEN kind = 'progress' THEN gross_to_date END) certified,
                COALESCE(SUM(CASE WHEN kind = 'progress' THEN retention_amount END), 0) held,
                COALESCE(SUM(CASE WHEN kind = 'retention_release' THEN net_amount END), 0) released,
                MAX(CASE WHEN kind = 'progress' THEN id END) latest_id")
            ->groupBy('product_id')->get()->keyBy('product_id');
        $latestPercent = $PC::whereIn('id', $clientAgg->pluck('latest_id')->filter()->all() ?: [0])->pluck('cumulative_percent', 'product_id');
        $subCosts = $by($PC::query()->toBase())->where('party', 'subcontractor')->where('kind', 'progress')->where('status', 'approved')
            ->groupBy('product_id')->selectRaw('product_id, SUM(gross_this) s')->pluck('s', 'product_id');
        $boqOriginal = $by(\App\Models\BoqItem::query()->toBase())->whereNull('variation_order_id')
            ->groupBy('product_id')->selectRaw('product_id, SUM(ROUND(quantity * unit_rate, 2)) s')->pluck('s', 'product_id');
        $approvedVo = $by(\App\Models\VariationOrder::query()->toBase())->where('status', 'approved')
            ->groupBy('product_id')->selectRaw('product_id, SUM(amount) s')->pluck('s', 'product_id');
        $materialsBy = $by(\App\Models\PurchaseOrder::query()->toBase())->whereNotIn('status', ['draft', 'cancelled'])
            ->groupBy('product_id')->selectRaw('product_id, SUM(subtotal) s')->pluck('s', 'product_id');
        $subCommittedBy = $by(\App\Models\Subcontract::query()->toBase())->where('facility_id', $facility->id)->whereNotIn('status', ['cancelled', 'terminated'])
            ->groupBy('product_id')->selectRaw('product_id, SUM(value) s')->pluck('s', 'product_id');
        // labour = present days × the employee's daily cost
        $presentDays = $by(\App\Models\EmployeeAttendance::query()->toBase())->where('status', 'present')
            ->groupBy('product_id', 'employee_id')->selectRaw('product_id, employee_id, COUNT(*) days')->get();
        $dailyCost = \App\Models\Employee::whereIn('id', $presentDays->pluck('employee_id')->unique()->all() ?: [0])->get()
            ->mapWithKeys(fn ($e) => [$e->id => (float) $e->daily_cost]);
        $laborBy = $presentDays->groupBy('product_id')
            ->map(fn ($rows) => $rows->sum(fn ($r) => $r->days * ($dailyCost[$r->employee_id] ?? 0)));

        $rows = $projects->map(function ($project) use ($facility, $clientAgg, $latestPercent, $subCosts, $boqOriginal, $approvedVo, $materialsBy, $subCommittedBy, $laborBy) {
            $pid = $project->id;
            $c = $clientAgg[$pid] ?? null;
            $certified = (float) ($c->certified ?? 0);
            $percent = (float) ($latestPercent[$pid] ?? 0);
            $held = (float) ($c->held ?? 0);
            $released = (float) ($c->released ?? 0);

            $signed = $project->contracts->where('facility_id', $facility->id)
                ->whereNotIn('status', ['draft', 'cancelled', 'terminated']);
            $contractValue = ((float) $signed->sum('total_amount') ?: round((float) ($boqOriginal[$pid] ?? 0), 2))
                + round((float) ($approvedVo[$pid] ?? 0), 2);

            $subCost = (float) ($subCosts[$pid] ?? 0);
            $labor = (float) ($laborBy[$pid] ?? 0);
            $materials = (float) ($materialsBy[$pid] ?? 0);
            $cost = $materials + $labor + $subCost;
            $subCommitted = (float) ($subCommittedBy[$pid] ?? 0);
            $forecastCost = $cost + max(0, $subCommitted - $subCost);

            return [
                'project' => $project,
                'contract_value' => $contractValue,
                'percent' => $percent,
                'certified' => $certified,
                'cost' => $cost,
                'earned_margin' => $certified - $cost,
                'margin' => $contractValue - $forecastCost,
                'held' => $held,
                'released' => $released,
                'outstanding' => $held - $released,
            ];
        });

        $totals = [
            'contract_value' => $rows->sum('contract_value'),
            'certified' => $rows->sum('certified'),
            'cost' => $rows->sum('cost'),
            'held' => $rows->sum('held'),
            'released' => $rows->sum('released'),
            'outstanding' => $rows->sum('outstanding'),
        ];

        return view('facility.projects.financial', compact('rows', 'totals'));
    }

    private function profitability(Product $project, $facility, array $projectCost): array
    {
        $contracts = $project->contracts->where('facility_id', $facility->id);
        $signed = $contracts->whereNotIn('status', ['draft', 'cancelled', 'terminated']);
        $contractIds = $contracts->pluck('id');

        // Client invoices: those on the project contracts + those issued from its payment certificates
        $certInvoiceIds = \App\Models\PaymentCertificate::where('product_id', $project->id)->where('party', 'client')->whereNotNull('invoice_id')->pluck('invoice_id');
        $invoices = $contractIds->isEmpty() && $certInvoiceIds->isEmpty()
            ? collect()
            : \App\Models\Invoice::where(fn ($q) => $q->whereIn('contract_id', $contractIds)->orWhereIn('id', $certInvoiceIds))
                ->where('invoice_type', '!=', \App\Services\FinancialStatsService::PURCHASE_TYPE)
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->get(['id', 'amount', 'net_amount', 'paid_amount', 'remaining_amount']);

        $collected = $invoices->isEmpty() && $contractIds->isEmpty()
            ? 0.0
            : (float) \App\Models\Payment::where(fn ($q) => $q->whereIn('invoice_id', $invoices->pluck('id'))
                ->orWhere(fn ($direct) => $direct->whereNull('invoice_id')->whereIn('contract_id', $contractIds)))
                ->where('status', 'confirmed')->sum('amount');

        // Revised contract value = signed contracts (or the BOQ when no contract yet) + approved variation orders
        $svc = app(\App\Services\ContractingService::class);
        $boq = $svc->boqSummary($project);
        $baseValue = (float) $signed->sum('total_amount') ?: $boq['original'];
        $contractValue = $baseValue + $boq['approved_variations'];
        // Subcontractors: approved certificates (gross, before retention) are a project cost
        $subcontract = (float) \App\Models\PaymentCertificate::where('product_id', $project->id)->where('party', 'subcontractor')
            ->where('kind', 'progress')->where('status', 'approved')->sum('gross_this');
        // Labour: every day an employee is marked present on this site costs his daily rate
        $laborDays = \App\Models\EmployeeAttendance::where('product_id', $project->id)
            ->where('status', 'present')
            ->with('employee')
            ->get();
        $labor = (float) $laborDays->sum(fn ($a) => $a->employee?->daily_cost ?? 0);

        $materials = (float) ($projectCost['committed_net'] ?? $projectCost['committed']);
        $cost = $materials + $labor + $subcontract;
        // المتبقي من عقود الباطن الموقعة التزام قادم يجب أن يدخل في الربح المتوقع،
        // وإلا ظهر المشروع الخاسر رابحا لأن التكاليف لم تصرف بعد.
        $subCommitted = (float) \App\Models\Subcontract::where('product_id', $project->id)
            ->where('facility_id', $facility->id)->whereNotIn('status', ['cancelled', 'terminated'])->sum('value');
        $subRemaining = max(0, $subCommitted - $subcontract);
        $forecastCost = $cost + $subRemaining;
        $profit = $contractValue - $forecastCost;
        $certified = (float) \App\Models\PaymentCertificate::where('product_id', $project->id)->where('party', 'client')
            ->where('kind', 'progress')->where('status', 'approved')->max('gross_to_date');
        return [
            'contract_value' => $contractValue,
            'draft_value' => (float) $contracts->where('status', 'draft')->sum('total_amount'),
            // No signed contract yet: the value shown is the bill of quantities
            'value_from_boq' => (float) $signed->sum('total_amount') <= 0,
            'invoiced' => (float) $invoices->sum(fn ($i) => (float) $i->amount),
            'collected' => $collected,
            'outstanding' => (float) $invoices->sum(fn ($i) => (float) $i->remaining_amount),
            'cost' => $cost,
            'materials' => $materials,
            'labor' => $labor,
            'labor_days' => $laborDays->count(),
            'subcontract' => $subcontract,
            'variations' => $boq['approved_variations'],
            'retention' => $svc->retentionHeld($project->id, 'client'),
            'schedule' => $svc->scheduleSummary($project),
            'profit' => $profit,
            'forecast_cost' => $forecastCost,
            'sub_remaining' => $subRemaining,
            'certified' => $certified,
            'earned_profit' => $certified - $cost,
            // No recorded costs yet: a margin would read 100% and mislead, so leave it unavailable
            'margin' => $contractValue > 0 && $forecastCost > 0 ? round($profit / $contractValue * 100, 1) : null,
            'billed_pct' => $contractValue > 0 ? min(100, round($invoices->sum(fn ($i) => (float) $i->amount) / $contractValue * 100)) : 0,
            'collected_pct' => $contractValue > 0 ? min(100, round($collected / $contractValue * 100)) : 0,
        ];
    }

    public function advance(Request $request, Product $project)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);

        $stages = $this->stagesFor($project);
        abort_if($stages->isEmpty(), 422, __('لا توجد مراحل معرفة لهذه الفئة'));

        $targetKey = $request->input('stage_id');
        if ($targetKey) {
            $next = $stages->firstWhere('id', (int) $targetKey);
            abort_unless($next, 422, __('مرحلة غير صالحة'));
        } else {
            $currentIndex = $stages->search(fn ($s) => $s->id === $project->lifecycle_stage_id);
            $next = $currentIndex !== false ? $stages->get($currentIndex + 1) : $stages->first();
            abort_unless($next, 422, __('المشروع في آخر مرحلة'));
        }

        // Inspection and handover need the work done: with a schedule, every phase must reach 100% (weighted).
        // Going back to an earlier stage is never blocked.
        $current = $stages->firstWhere('id', $project->lifecycle_stage_id);
        $forward = !$current || (int) $next->order > (int) $current->order;
        if ($forward && in_array($next->key, ['inspection', 'handover'], true)) {
            $phases = \App\Models\ProjectPhase::where('product_id', $project->id)->get(['progress', 'weight']);
            $totalWeight = $phases->sum(fn ($p) => (float) ($p->weight ?: 1));
            if ($phases->isNotEmpty() && $totalWeight > 0) {
                $done = round($phases->sum(fn ($p) => (float) $p->progress * (float) ($p->weight ?: 1)) / $totalWeight, 1);
                if ($done < 100) {
                    return back()->withErrors(['stage_id' => __('لا يمكن الانتقال إلى :stage قبل اكتمال التنفيذ. نسبة الإنجاز الحالية :pct%، حدث نسب المراحل في الجدول الزمني أولا.', [
                        'stage' => $next->translations->forLocale(app()->getLocale())->name ?? $next->key,
                        'pct' => rtrim(rtrim(number_format($done, 1, '.', ''), '0'), '.'),
                    ])]);
                }
            }
        }

        // Validate + collect the dynamic fields defined for the target stage
        $fields = \App\Models\StageAttribute::where('stage_key', $next->key)->get();
        $values = [];
        foreach ($fields as $f) {
            $v = $request->input('stage_fields.' . $f->id);
            if ($f->required && ($v === null || $v === '')) {
                return back()->withErrors(['stage_fields.' . $f->id => __('هذا الحقل مطلوب للانتقال')]);
            }
            if ($v !== null && $v !== '') {
                $values[$f->id] = $v;
            }
        }

        DB::transaction(function () use ($project, $next, $request, $values) {
            $from = $project->lifecycle_stage_id;
            $info = (array) ($project->additional_info ?? []);
            $info['stages'][$next->key] = $values;
            $project->update([
                'lifecycle_stage_id' => $next->id,
                'stage_entered_at' => now(),
                'additional_info' => $info,
            ]);

            // Find or create a status row for this stage so the audit log
            // reads like the reference project's StageTransitionLog.
            $status = Status::firstOrCreate(
                ['name' => 'stage:' . $next->key],
                ['display_name' => $next->translations->forLocale('ar')->name ?? $next->key, 'color' => '#f59e0b', 'is_active' => true, 'order' => $next->order]
            );

            Statusable::create([
                'status_id' => $status->id,
                'statusable_type' => Product::class,
                'statusable_id' => $project->id,
                'user_id' => Auth::id(),
                'notes' => __('انتقال من مرحلة #:from إلى #:to', [
                    'from' => $from,
                    'to' => $next->id,
                ]) . ($request->input('notes') ? ' — ' . $request->input('notes') : ''),
            ]);
        });

        return back()->with('success', __('تم الانتقال للمرحلة التالية'));
    }

    public function requestApproval(Request $request, Product $project)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);

        $data = $request->validate([
            'type' => 'required|in:stage_advance,contract_sign,award,general',
            'notes' => 'nullable|string|max:500',
        ]);

        \App\Models\Approval::create([
            'approvable_type' => Product::class,
            'approvable_id' => $project->id,
            'requested_by' => Auth::id(),
            'type' => $data['type'],
            'status' => 'pending',
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('success', __('تم إرسال طلب الموافقة'));
    }

    public function decideApproval(Request $request, \App\Models\Approval $approval)
    {
        $facility = $this->facility();
        $project = $approval->approvable;
        abort_unless($project instanceof Product && $project->facility_id === $facility->id, 404);
        abort_unless($approval->status === 'pending', 422, __('تم البت في هذا الطلب مسبقا'));

        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'notes' => 'nullable|string|max:500',
        ]);

        $approval->update([
            'status' => $data['decision'],
            'decided_by' => Auth::id(),
            'decided_at' => now(),
            'notes' => $data['notes'] ?? $approval->notes,
        ]);

        return back()->with('success', __('تم تسجيل القرار'));
    }

    /** Add a team member to the project (who may see it when their role is limited to assigned projects). */
    public function storeMember(Request $request, Product $project)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);
        $data = $request->validate([
            'user_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('facility_user', 'user_id')->where('facility_id', $facility->id)],
        ]);
        $exists = DB::table('product_user_relations')->where('product_id', $project->id)->where('user_id', $data['user_id'])
            ->where('relation_type', \App\Support\FacilityAccess::PROJECT_MEMBER)->exists();
        if (!$exists) {
            DB::table('product_user_relations')->insert(['product_id' => $project->id, 'user_id' => $data['user_id'], 'relation_type' => \App\Support\FacilityAccess::PROJECT_MEMBER, 'created_at' => now(), 'updated_at' => now()]);
            \App\Support\AuditTrail::event($facility->id, $project, null, 'members', null, ['members' => '+ ' . \App\Models\User::whereKey($data['user_id'])->value('name')]);
        }

        return back()->with('success', __('تمت إضافة العضو لفريق المشروع'));
    }

    public function destroyMember(Product $project, \App\Models\User $user)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);
        $deleted = DB::table('product_user_relations')->where('product_id', $project->id)->where('user_id', $user->id)
            ->where('relation_type', \App\Support\FacilityAccess::PROJECT_MEMBER)->delete();
        if ($deleted) {
            \App\Support\AuditTrail::event($facility->id, $project, null, 'members', ['members' => $user->name], ['members' => '—']);
        }

        return back()->with('success', __('تمت إزالة العضو من فريق المشروع'));
    }

    public function storeVisit(Request $request, Product $project)
    {
        $facility = $this->facility();
        abort_unless($project->facility_id === $facility->id, 404);

        $data = $request->validate([
            'user_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('facility_user', 'user_id')->where('facility_id', $facility->id)],
            'planned_at' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        SiteVisit::create([
            'facility_id' => $facility->id,
            'product_id' => $project->id,
            'user_id' => $data['user_id'],
            'planned_at' => $data['planned_at'],
            'notes' => $data['notes'] ?? null,
            'status' => 'planned',
        ]);

        return back()->with('success', __('تمت جدولة الزيارة'));
    }
}
