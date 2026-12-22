<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\Quote;
use App\Enums\QuoteStatus;
use App\Enums\DiscountMethod;
use Illuminate\Validation\Rule;

class FacilityQuoteController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function rules($facility): array
    {
        return \App\Support\Translations::rules(['title']) + [
            'title' => 'required_without:translations|nullable|string|max:255',
            'client_id' => ['nullable', Rule::exists('clients', 'id')->where('facility_id', $facility->id)],
            'client_name' => 'nullable|string|max:255',
            'client_email' => 'nullable|email|max:255',
            'client_phone' => 'nullable|string|max:30',
            'status' => 'required|in:' . implode(',', array_column(QuoteStatus::cases(), 'value')),
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string',
            'items' => 'nullable|array',
            'items.*.name' => 'required|string|max:255',
            'items.*.description' => 'nullable|string',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.unit_price' => 'required|numeric|min:0',
            'terms' => 'nullable|array',
            'terms.*.title' => 'required|string|max:255',
            'terms.*.content' => 'nullable|string',
            'discounts' => 'nullable|array',
            'discounts.*.name' => 'required|string|max:255',
            'discounts.*.method' => 'required|in:' . implode(',', array_column(DiscountMethod::cases(), 'value')),
            'discounts.*.value' => 'required|numeric|min:0',
            'discounts.*.condition' => 'nullable|string|max:255',
        ];
    }

    private function syncChildren(Quote $quote, array $data): void
    {
        $quote->items()->delete();
        foreach ($data['items'] ?? [] as $i => $item) {
            $quote->items()->create($item + ['sort_order' => $i]);
        }

        $quote->terms()->delete();
        foreach ($data['terms'] ?? [] as $i => $term) {
            $quote->terms()->create($term + ['sort_order' => $i]);
        }

        $quote->discounts()->delete();
        foreach ($data['discounts'] ?? [] as $i => $discount) {
            $quote->discounts()->create($discount + ['sort_order' => $i]);
        }
    }

    public function index(Request $request)
    {
        $facility = $this->facility();

        $cfFields = \App\Support\CustomFields::fields('quote', $facility->id);
        $query = Quote::where('facility_id', $facility->id)
            ->withCount('items')
            ->with(['items', 'discounts'])
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q2) use ($request) {
                $q2->where('title', 'like', '%' . $request->search . '%')
                    ->orWhere('quote_number', 'like', '%' . $request->search . '%')
                    ->orWhere('client_name', 'like', '%' . $request->search . '%');
            }))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));
        \App\Support\CustomFields::applyFilters($query, 'quote', $cfFields, (array) $request->input('cff'));
        $quotes = $query->latest()->paginate(15)->withQueryString();
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = \App\Support\CustomFields::valuesForMany('quote', $quotes->pluck('id'), $facility->id);

        // Pipeline strip: how many quotes and how much money sit in each status.
        $pipeline = Quote::where('facility_id', $facility->id)
            ->with(['items', 'discounts'])
            ->get()
            ->groupBy(fn ($q) => $q->status->value)
            ->map(fn ($group) => ['count' => $group->count(), 'total' => $group->sum(fn ($q) => $q->total_with_tax)]);

        return view('facility.quotes.index', compact('quotes', 'pipeline', 'cfFields', 'cfColumns', 'cfValues'));
    }

    public function create()
    {
        $facility = $this->facility();

        $quote = new Quote();
        $quoteNumber = \App\Support\DocumentNumber::next($facility->id, 'quotes', 'quote_number', 'QT');
        $statuses = QuoteStatus::cases();
        $methods = DiscountMethod::cases();

        $clients = \App\Support\FacilityClients::options($facility);

        return view('facility.quotes.create', compact('quote', 'quoteNumber', 'statuses', 'methods', 'clients'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        \App\Support\CustomFields::validate($request, 'quote', $facility->id);
        $client = \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? null);

        $quote = DB::transaction(function () use ($facility, $data, $client, $request) {
            $quote = Quote::create([
                'facility_id' => $facility->id,
                'created_by' => Auth::id(),
                'quote_number' => \App\Support\DocumentNumber::next($facility->id, 'quotes', 'quote_number', 'QT'),
                'title' => $data['title'],
                'client_id' => $client?->id,
                'client_name' => $client?->name,
                'client_email' => $client?->email,
                'client_phone' => $client?->phone,
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
                'tax_rate' => isset($data['tax_rate']) ? ($data['tax_rate'] / 100) : 0.15,
            ]);

            $this->syncChildren($quote, $data);
            \App\Support\Translations::syncFromRequest($quote, $request, ['title']);
            \App\Support\CustomFields::save($quote, $request->input('cf'));

            return $quote;
        });

        return redirect()->route('facility.quotes.show', $quote)->with('success', __('تم إنشاء عرض السعر بنجاح'));
    }

    public function show(Quote $quote)
    {
        $facility = $this->facility();
        abort_unless($quote->facility_id === $facility->id, 404);
        $quote->load(['items', 'terms', 'discounts']);

        return view('facility.quotes.show', compact('quote'));
    }

    /**
     * One click from a won quote to running work: mark the quote accepted, create
     * (or reuse) its project, then open the contract form already filled from the
     * quote. Saving that contract generates the down payment and progress claims.
     */
    public function convertToProject(Quote $quote)
    {
        $facility = $this->facility();
        abort_unless($quote->facility_id === $facility->id, 404);
        abort_if($quote->status === QuoteStatus::Rejected, 422, __('لا يمكن تحويل عرض سعر مرفوض'));
        $quote->load(['items', 'discounts', 'terms']);

        $project = \App\Models\Product::where('facility_id', $facility->id)
            ->projects()
            ->where('additional_info->source_quote_id', $quote->id)
            ->first();

        if (!$project) {
            $recent = \App\Models\Product::where('facility_id', $facility->id)->projects()->latest();
            $categoryId = (clone $recent)->whereNotNull('category_id')->value('category_id')
                ?? \App\Models\Category::whereHas('productLifecycleStages')->value('id')
                ?? \App\Models\Category::value('id');
            $cityId = (clone $recent)->whereNotNull('city_id')->value('city_id')
                ?? DB::table('cities')->orderBy('id')->value('id');
            $stage = \App\Models\CategoryProductLifecycleStage::where('category_id', $categoryId)->orderBy('order')->first();

            $project = DB::transaction(function () use ($quote, $facility, $categoryId, $cityId, $stage) {
                $project = \App\Models\Product::create([
                    'facility_id' => $facility->id,
                    'category_id' => $categoryId,
                    'city_id' => $cityId,
                    'lifecycle_stage_id' => $stage?->id,
                    'stage_entered_at' => now(),
                    'additional_info' => ['source_quote_id' => $quote->id, 'client_name' => $quote->client_name],
                ]);

                \App\Models\ProductTranslation::create([
                    'product_id' => $project->id,
                    'locale' => app()->getLocale(),
                    'title' => $quote->title ?: $quote->quote_number,
                    'description' => trim(($quote->client_name ? __('العميل') . ': ' . $quote->client_name . "\n" : '') . ($quote->notes ?? '')) ?: null,
                ]);

                return $project;
            });
        }

        // The quotation lines become the project's bill of quantities (only if it is still empty)
        app(\App\Services\ContractingService::class)->importQuoteItems($project, $quote->loadMissing('items'));

        if ($quote->status !== QuoteStatus::Accepted) {
            $quote->update(['status' => QuoteStatus::Accepted]);
        }

        // Already has a contract? go straight to the project.
        if (\App\Models\Contract::where('product_id', $project->id)->where('facility_id', $facility->id)->exists()) {
            return redirect()->route('facility.projects.show', $project)
                ->with('success', __('المشروع موجود ومربوط بعقد — هذه صفحته'));
        }

        return redirect()->route('facility.contracts.create')
            ->withInput([
                'product_id' => $project->id,
                'contract_type' => 'execution',
                // Contract value before VAT (VAT is added on each invoice), client carried over from the quote
                'total_amount' => round($quote->total, 2),
                'client_id' => $quote->client_id,
                'client_name' => $quote->client_name,
                'client_phone' => $quote->client_phone,
                'start_date' => now()->toDateString(),
                'terms_conditions' => $quote->terms->pluck('content')->filter()->implode("\n"),
            ])
            ->with('success', __('تم إنشاء المشروع من عرض السعر. راجع بيانات العقد واحفظه، والفوترة بعدها بالمستخلصات من صفحة المشروع.'));
    }

    public function edit(Quote $quote)
    {
        $facility = $this->facility();
        abort_unless($quote->facility_id === $facility->id, 404);
        $quote->load(['items', 'terms', 'discounts']);

        $quoteNumber = $quote->quote_number;
        $statuses = QuoteStatus::cases();
        $methods = DiscountMethod::cases();

        $clients = \App\Support\FacilityClients::options($facility);

        return view('facility.quotes.edit', compact('quote', 'quoteNumber', 'statuses', 'methods', 'clients'));
    }

    public function update(Request $request, Quote $quote)
    {
        $facility = $this->facility();
        abort_unless($quote->facility_id === $facility->id, 404);
        $data = $request->validate($this->rules($facility));
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first() ?? $quote->title;
        \App\Support\CustomFields::validate($request, 'quote', $facility->id);
        $client = \App\Models\Client::resolve($facility, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['client_name'] ?? null);

        DB::transaction(function () use ($quote, $data, $client, $request) {
            $attrs = collect($data)->only([
                'title', 'status', 'notes',
            ])->all() + [
                'client_id' => $client?->id,
                'client_name' => $client?->name,
                'client_email' => $client?->email,
                'client_phone' => $client?->phone,
            ];
            if (isset($data['tax_rate'])) {
                $attrs['tax_rate'] = $data['tax_rate'] / 100;
            }
            $quote->update($attrs);

            $this->syncChildren($quote, $data);
            \App\Support\Translations::syncFromRequest($quote, $request, ['title']);
            \App\Support\CustomFields::save($quote, $request->input('cf'));
        });

        return redirect()->route('facility.quotes.show', $quote)->with('success', __('تم تحديث عرض السعر بنجاح'));
    }

    public function destroy(Quote $quote)
    {
        $facility = $this->facility();
        abort_unless($quote->facility_id === $facility->id, 404);
        $quote->delete();

        return redirect()->route('facility.quotes.index')->with('success', __('تم حذف عرض السعر'));
    }

    /**
     * تحميل عرض السعر كملف PDF
     */
    public function download(Quote $quote, \App\Services\QuotePdfService $pdf)
    {
        $facility = $this->facility();
        abort_unless($quote->facility_id === $facility->id, 404);

        return $pdf->download($quote);
    }

    /**
     * اقتراح سعر بند بالذكاء الاصطناعي
     */
    public function suggestPrice(Request $request, \App\Services\QuotePricingService $pricing)
    {
        $this->facility();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'nullable|string|max:50',
        ]);

        $price = $pricing->suggest($data['name'], $data['unit'] ?? null);

        if ($price === null) {
            return response()->json(['price' => null, 'message' => __('خدمة الاقتراح غير متاحة حاليا')], 422);
        }

        return response()->json(['price' => $price]);
    }
}
