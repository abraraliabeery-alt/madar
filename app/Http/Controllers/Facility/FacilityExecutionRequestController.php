<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ExecutionRequest;
use App\Models\ExecutionRequestTranslation;
use App\Models\ExecutionBid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FacilityExecutionRequestController extends Controller
{
    public function workspace()
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        $requestsQuery = ExecutionRequest::query()
            ->where('facility_id', $facility->id)
            ->withCount('bids');

        $stats = [
            'total_requests' => (clone $requestsQuery)->count(),
            'open_requests' => (clone $requestsQuery)->where('status', 'open')->count(),
            'awarded_requests' => (clone $requestsQuery)->where('status', 'awarded')->count(),
            'closed_requests' => (clone $requestsQuery)->whereIn('status', ['completed', 'closed', 'cancelled'])->count(),
            'total_bids' => ExecutionBid::whereIn('execution_request_id', function ($q) use ($facility) {
                $q->select('id')->from('execution_requests')->where('facility_id', $facility->id);
            })->count(),
        ];

        $recentRequests = ExecutionRequest::query()
            ->where('facility_id', $facility->id)
            ->with(['translations'])
            ->withCount('bids')
            ->latest()
            ->take(10)
            ->get();

        $myExecutorBids = ExecutionBid::query()
            ->where('executor_user_id', Auth::id())
            ->with(['request.translations'])
            ->latest()
            ->take(10)
            ->get();

        return view('facility.execution_requests.workspace', compact('facility', 'stats', 'recentRequests', 'myExecutorBids'));
    }

    public function index()
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        $requests = ExecutionRequest::query()
            ->where('facility_id', $facility->id)
            ->with(['translations'])
            ->withCount('bids')
            ->when(request('status') === 'open', fn ($query) => $query->where('status', 'open'))
            ->latest()
            ->paginate(15)->withQueryString();

        return view('facility.execution_requests.index', compact('facility', 'requests'));
    }

    public function create()
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        $locales = config('locales.available');

        return view('facility.execution_requests.create', compact('facility', 'locales'));
    }

    public function store(Request $request)
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        $data = $request->validate([
            'type' => 'nullable|string|max:100',
            'priority' => 'nullable|in:low,normal,medium,high,urgent',
            'budget_min' => 'nullable|numeric|min:0',
            'budget_max' => 'nullable|numeric|min:0|gte:budget_min',
            'due_date' => 'nullable|date|after_or_equal:today',
            'project_id' => 'nullable|exists:projects,id',
            'product_id' => 'nullable|exists:products,id',
            'bid_requirements' => 'nullable|array',
            'bid_requirements.required_attachments_min' => 'nullable|integer|min:0|max:10',
            'bid_requirements.required_attachments' => 'nullable|array|max:20',
            'bid_requirements.required_attachments.*.key' => 'nullable|string|max:50',
            'bid_requirements.required_attachments.*.label' => 'nullable|string|max:100',
            'bid_requirements.required_attachments.*.required' => 'nullable|boolean',
            'bid_requirements.required_attachments.*.category' => 'nullable|string|max:30',
            'bid_requirements.required_fields' => 'nullable|array',
            'bid_requirements.required_fields.*' => 'nullable|string|in:price_total,message,technical_plan,declaration',
            'translations' => 'required|array',
            'translations.*.locale' => 'required|string|in:' . implode(',', array_keys(config('locales.available'))) . '|distinct',
            'translations.*.title' => 'required|string|max:255',
            'translations.*.description' => 'nullable|string',
        ]);

        $requiredFields = array_values(array_unique(array_filter((array) data_get($data, 'bid_requirements.required_fields', []))));
        if (empty($requiredFields)) {
            $requiredFields = ['price_total', 'message', 'technical_plan', 'declaration'];
        }

        $requiredAttachmentsMin = (int) data_get($data, 'bid_requirements.required_attachments_min', 1);
        if ($requiredAttachmentsMin < 0) {
            $requiredAttachmentsMin = 0;
        }
        if ($requiredAttachmentsMin > 10) {
            $requiredAttachmentsMin = 10;
        }

        $requiredAttachments = [];
        $rawRequiredAttachments = (array) data_get($data, 'bid_requirements.required_attachments', []);
        foreach (array_slice($rawRequiredAttachments, 0, 20) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            if ($key === '') {
                continue;
            }
            $requiredAttachments[] = [
                'key' => mb_substr($key, 0, 50),
                'label' => mb_substr(trim((string) ($row['label'] ?? $key)), 0, 100),
                'required' => (bool) ($row['required'] ?? false),
                'category' => mb_substr(trim((string) ($row['category'] ?? '')), 0, 30),
            ];
        }

        $executionRequest = ExecutionRequest::create([
            'facility_id' => $facility->id,
            'project_id' => $data['project_id'] ?? null,
            'product_id' => $data['product_id'] ?? null,
            'type' => $data['type'] ?? null,
            'status' => 'open',
            'priority' => \App\Enums\ExecutionRequestPriority::normalize($data['priority'] ?? null)->value,
            'budget_min' => $data['budget_min'] ?? null,
            'budget_max' => $data['budget_max'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'data' => [
                'created_by_user_id' => Auth::id(),
                'bid_requirements' => [
                    'required_attachments_min' => $requiredAttachmentsMin,
                    'required_attachments' => $requiredAttachments,
                    'required_fields' => $requiredFields,
                ],
            ],
        ]);

        foreach ($data['translations'] as $translationData) {
            if (!empty($translationData['title'])) {
                ExecutionRequestTranslation::create([
                    'execution_request_id' => $executionRequest->id,
                    'locale' => $translationData['locale'],
                    'title' => $translationData['title'],
                    'description' => $translationData['description'] ?? null,
                ]);
            }
        }

        return redirect()->route('facility.execution-requests.show', $executionRequest)->with('success', __('تم إنشاء طلب التنفيذ بنجاح'));
    }

    public function show(ExecutionRequest $executionRequest)
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        abort_unless($executionRequest->facility_id === $facility->id, 404);

        $executionRequest->load(['translations', 'bids.executorUser']);

        // Executors a manual bid can be entered on behalf of (users of supplier/factory/subcontractor facilities)
        $executors = \App\Models\User::whereHas('facilities', function ($q) use ($facility) {
            $q->whereIn('facilities.facility_category_id', [5, 12, 13])
                ->where('facilities.id', '!=', $facility->id);
        })->select('id', 'name', 'email')->get();

        return view('facility.execution_requests.show', compact('facility', 'executionRequest', 'executors'));
    }

    public function edit(ExecutionRequest $executionRequest)
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        abort_unless($executionRequest->facility_id === $facility->id, 404);
        abort_if($executionRequest->status === 'awarded', 422, __('لا يمكن تعديل طلب مرسى'));

        $executionRequest->load('translations');
        $locales = config('locales.available');

        return view('facility.execution_requests.edit', compact('facility', 'executionRequest', 'locales'));
    }

    public function update(Request $request, ExecutionRequest $executionRequest)
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        abort_unless($executionRequest->facility_id === $facility->id, 404);
        abort_if($executionRequest->status === 'awarded', 422, __('لا يمكن تعديل طلب مرسى'));

        $data = $request->validate([
            'type' => 'nullable|string|max:100',
            'priority' => 'nullable|in:low,normal,medium,high,urgent',
            'budget_min' => 'nullable|numeric|min:0',
            'budget_max' => 'nullable|numeric|min:0|gte:budget_min',
            'due_date' => 'nullable|date',
            'translations' => 'nullable|array',
            'translations.*.locale' => 'required|string|in:' . implode(',', array_keys(config('locales.available'))),
            'translations.*.title' => 'required|string|max:255',
            'translations.*.description' => 'nullable|string',
        ]);

        $executionRequest->update([
            'type' => $data['type'] ?? $executionRequest->type,
            'priority' => \App\Enums\ExecutionRequestPriority::normalize($data['priority'] ?? $executionRequest->priority)->value,
            'budget_min' => $data['budget_min'] ?? $executionRequest->budget_min,
            'budget_max' => $data['budget_max'] ?? $executionRequest->budget_max,
            'due_date' => $data['due_date'] ?? $executionRequest->due_date,
        ]);

        foreach ((array) ($data['translations'] ?? []) as $t) {
            if (empty($t['title'])) continue;
            ExecutionRequestTranslation::updateOrCreate(
                ['execution_request_id' => $executionRequest->id, 'locale' => $t['locale']],
                ['title' => $t['title'], 'description' => $t['description'] ?? null]
            );
        }

        return redirect()->route('facility.execution-requests.show', $executionRequest)->with('success', __('تم تحديث طلب التنفيذ'));
    }

    public function cancel(ExecutionRequest $executionRequest)
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        abort_unless($executionRequest->facility_id === $facility->id, 404);
        abort_if($executionRequest->status === 'awarded', 422, __('لا يمكن إلغاء طلب مرسى'));

        $executionRequest->update(['status' => 'cancelled']);
        $executionRequest->bids()->where('status', 'pending')->update(['status' => 'rejected']);

        return redirect()->route('facility.execution-requests.index')->with('success', __('تم إلغاء الطلب'));
    }

    public function storeBid(Request $request, ExecutionRequest $executionRequest)
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        if (!$facility->isExecutionEligible()) {
            return redirect()->back()->withErrors([
                'execution' => __('تصنيف منشأتك الحالي لا يسمح بتقديم عروض تنفيذ. الرجاء التواصل مع الإدارة لتفعيل منشأتك كمنفذ.')
            ]);
        }

        abort_unless($executionRequest->facility_id === $facility->id, 404);
        abort_if($executionRequest->status !== 'open', 422, __('الطلب ليس مفتوحا لاستقبال عروض'));

        $data = $request->validate([
            'executor_user_id' => 'required|exists:users,id',
            'price_total' => 'nullable|numeric|min:0',
            'duration_days' => 'nullable|integer|min:1',
            'warranty_months' => 'nullable|integer|min:0',
            'notes' => 'nullable|string',
        ]);

        $bid = ExecutionBid::create([
            'execution_request_id' => $executionRequest->id,
            'executor_user_id' => $data['executor_user_id'],
            'executor_facility_id' => \App\Models\User::find($data['executor_user_id'])?->facilities()->value('facilities.id'),
            'price_total' => $data['price_total'] ?? null,
            'currency' => 'SAR',
            'duration_days' => $data['duration_days'] ?? null,
            'warranty_months' => $data['warranty_months'] ?? null,
            'status' => 'pending',
            'data' => [
                'notes' => $data['notes'] ?? null,
            ],
        ]);

        return redirect()->route('facility.execution-requests.show', $executionRequest)->with('success', __('تم إضافة عرض المنفذ بنجاح'));
    }

    /**
     * Award a bid: marks it accepted, rejects pending siblings, marks the
     * request awarded, and auto-generates the execution project (parent
     * product) entering the 'execution' stage — closing the loop:
     * request -> bids -> award -> project.
     */
    public function acceptBid(ExecutionRequest $executionRequest, ExecutionBid $bid)
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        abort_unless($executionRequest->facility_id === $facility->id, 404);
        abort_unless($bid->execution_request_id === $executionRequest->id, 404);
        abort_if($bid->status === 'accepted', 422, __('العرض مرسى مسبقا'));
        abort_if($executionRequest->status === 'awarded', 422, __('الطلب مرسى مسبقا على عرض آخر'));

        $product = \Illuminate\Support\Facades\DB::transaction(function () use ($executionRequest, $bid, $facility) {
            $bid->update(['status' => 'accepted']);
            $executionRequest->bids()
                ->where('id', '<>', $bid->id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);
            $executionRequest->update(['status' => 'awarded']);

            if ($executionRequest->product_id) {
                return \App\Models\Product::find($executionRequest->product_id);
            }

            $categoryId = \App\Models\Category::query()->value('id');
            $stage = \App\Models\CategoryProductLifecycleStage::where('category_id', $categoryId)
                    ->where('key', 'execution')->first()
                ?? \App\Models\CategoryProductLifecycleStage::where('category_id', $categoryId)
                    ->orderBy('order')->first();

            $data = (array) ($executionRequest->data ?? []);
            $product = \App\Models\Product::create([
                'facility_id' => $facility->id,
                'category_id' => $categoryId,
                'city_id' => $data['city_id'] ?? $executionRequest->city_id ?? $facility->city_id ?? \Illuminate\Support\Facades\DB::table('cities')->value('id'),
                'address' => $data['address'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'lifecycle_stage_id' => $stage?->id,
                'stage_entered_at' => now(),
            ]);

            foreach ($executionRequest->translations as $t) {
                \App\Models\ProductTranslation::create([
                    'product_id' => $product->id,
                    'locale' => $t->locale,
                    'title' => $t->title ?: ('مشروع الطلب #' . $executionRequest->id),
                    'description' => $t->description,
                ]);
            }
            if ($executionRequest->translations->isEmpty()) {
                \App\Models\ProductTranslation::create([
                    'product_id' => $product->id,
                    'locale' => 'ar',
                    'title' => 'مشروع الطلب #' . $executionRequest->id,
                ]);
            }

            $executionRequest->update(['product_id' => $product->id]);
            return $product;
        });

        return redirect()->route('facility.projects.show', $product)
            ->with('success', __('تمت الترسية على العرض — ولد مشروع التنفيذ في مرحلة التنفيذ'));
    }
}
