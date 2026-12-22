<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use Illuminate\Validation\Rule;

class FacilityLeadController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function staffUsers($facility)
    {
        return $facility->staff()->orderBy('users.name')->get(['users.id', 'users.name']);
    }

    private function rules(int $facilityId): array
    {
        return \App\Support\Translations::rules(['name', 'notes']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'source' => 'nullable|in:' . implode(',', array_keys(Lead::SOURCES)),
            'stage' => 'required|in:' . implode(',', array_keys(Lead::STAGES)),
            'lost_reason' => 'nullable|required_if:stage,lost|in:' . implode(',', array_keys(Lead::LOST_REASONS)),
            'interest_type' => 'nullable|in:buy,rent',
            'project_type' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:255',
            // only this company's own properties / projects and staff
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('facility_id', $facilityId)],
            'assigned_to' => ['nullable', Rule::exists('facility_user', 'user_id')->where('facility_id', $facilityId)],
            'budget' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ];
    }

    /** Field names for validation messages. */
    private function attributes(): array
    {
        return ['lost_reason' => __('سبب الخسارة')];
    }

    /** Another lead of this company with the same phone (the same client entered twice). */
    private function duplicateOf(Lead $lead): ?Lead
    {
        return blank($lead->phone) ? null : Lead::where('facility_id', $lead->facility_id)
            ->where('phone', $lead->phone)->whereKeyNot($lead->id)->first();
    }

    private function checkAccess(Lead $lead): void
    {
        abort_unless($lead->facility_id === Auth::user()->facilities()->firstOrFail()->id, 404);
    }

    /**
     * لوحة العملاء المحتملين (كانبان حسب المرحلة)
     */
    public function index(Request $request)
    {
        $facility = $this->facility();

        $cfFields = \App\Support\CustomFields::fields('lead', $facility->id);
        $query = Lead::where('facility_id', $facility->id)
            ->with(['product.translations', 'assignedTo', 'nextFollowUp'])
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q2) use ($request) {
                $q2->where('name', 'like', '%' . $request->search . '%')
                    ->orWhere('phone', 'like', '%' . $request->search . '%');
            }))
            ->when($request->filled('assigned_to'), fn ($q) => $q->where('assigned_to', $request->assigned_to));
        \App\Support\CustomFields::applyFilters($query, 'lead', $cfFields, (array) $request->input('cff'));
        $leads = $query->latest()->get();
        $cfColumns = $cfFields->where('show_in_card', true)->values();
        $cfValues = \App\Support\CustomFields::valuesForMany('lead', $leads->pluck('id'), $facility->id);

        $byStage = $leads->groupBy('stage');
        $users = $this->staffUsers($facility);

        $stats = [
            'total' => $leads->count(),
            'new' => $byStage->get('new', collect())->count(),
            'won' => $byStage->get('won', collect())->count(),
            'due_followups' => $leads->filter(fn ($l) => in_array($l->stage, Lead::OPEN_STAGES, true) && ($f = $l->nextFollowUp->first()) && $f->follow_up_at <= now())->count(),
        ];

        return view('facility.leads.index', compact('leads', 'byStage', 'stats', 'users', 'cfFields', 'cfColumns', 'cfValues'));
    }

    public function create()
    {
        $facility = $this->facility();
        $lead = new Lead(['stage' => 'new']);
        $products = $facility->products()->with('translations')->get();
        $users = $this->staffUsers($facility);

        return view('facility.leads.create', compact('lead', 'products', 'users'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility->id), [], $this->attributes());
        $data['lost_reason'] = $data['stage'] === Lead::STAGE_LOST ? ($data['lost_reason'] ?? null) : null;
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first();
        // The name may come in any language tab; with none filled the form shows an error instead of failing to save
        if (blank($data['name'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => __('validation.required', ['attribute' => __('validation.attributes.name')])]);
        }
        \App\Support\CustomFields::validate($request, 'lead', $facility->id);

        $lead = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $facility, $request) {
            $lead = Lead::create(collect($data)->except('translations')->all() + ['facility_id' => $facility->id]);
            \App\Support\Translations::syncFromRequest($lead, $request, ['name', 'notes']);

            LeadActivity::create([
                'lead_id' => $lead->id,
                'user_id' => Auth::id(),
                'type' => 'note',
                'body' => 'تم إنشاء العميل المحتمل',
            ]);
            \App\Support\CustomFields::save($lead, $request->input('cf'));

            return $lead;
        });
        $message = __('تم إضافة العميل المحتمل بنجاح');
        if ($duplicate = $this->duplicateOf($lead)) {
            $message .= ' — ' . __('تنبيه: رقم الجوال مسجل أيضا للعميل المحتمل «:name»', ['name' => $duplicate->name]);
        }

        return redirect()->route('facility.leads.index')->with('success', $message);
    }

    public function show(Lead $lead)
    {
        $this->checkAccess($lead);
        $lead->load(['product.translations', 'assignedTo', 'activities.user', 'quote', 'tender']);

        return view('facility.leads.show', compact('lead'));
    }

    public function edit(Lead $lead)
    {
        $this->checkAccess($lead);
        $facility = $this->facility();
        $products = $facility->products()->with('translations')->get();
        $users = $this->staffUsers($facility);

        return view('facility.leads.edit', compact('lead', 'products', 'users'));
    }

    public function update(Request $request, Lead $lead)
    {
        $this->checkAccess($lead);
        $data = $request->validate($this->rules($lead->facility_id), [], $this->attributes());
        $data['lost_reason'] = $data['stage'] === Lead::STAGE_LOST ? ($data['lost_reason'] ?? null) : null;
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first() ?? $lead->name;
        // The name may come in any language tab; with none filled the form shows an error instead of failing to save
        if (blank($data['name'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => __('validation.required', ['attribute' => __('validation.attributes.name')])]);
        }
        \App\Support\CustomFields::validate($request, 'lead', $lead->facility_id);
        \Illuminate\Support\Facades\DB::transaction(function () use ($lead, $data, $request) {
            $lead->update(collect($data)->except('translations')->all());
            \App\Support\Translations::syncFromRequest($lead, $request, ['name', 'notes']);
            \App\Support\CustomFields::save($lead, $request->input('cf'));
        });

        return redirect()->route('facility.leads.index')->with('success', __('تم تحديث العميل المحتمل بنجاح'));
    }

    public function destroy(Lead $lead)
    {
        $this->checkAccess($lead);
        $lead->delete();

        return redirect()->route('facility.leads.index')->with('success', __('تم حذف العميل المحتمل'));
    }

    /**
     * تغيير المرحلة من لوحة الكانبان
     */
    public function updateStage(Request $request, Lead $lead)
    {
        $this->checkAccess($lead);
        $data = $request->validate([
            'stage' => 'required|in:' . implode(',', array_keys(Lead::STAGES)),
            'lost_reason' => 'nullable|required_if:stage,lost|in:' . implode(',', array_keys(Lead::LOST_REASONS)),
        ], [], $this->attributes());

        $lead->update(['stage' => $data['stage'], 'lost_reason' => $data['stage'] === Lead::STAGE_LOST ? $data['lost_reason'] : null]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'stage' => $lead->stage]);
        }
        return back()->with('success', __('تم تحديث المرحلة'));
    }

    /**
     * إضافة نشاط/ملاحظة على العميل
     */
    public function storeActivity(Request $request, Lead $lead)
    {
        $this->checkAccess($lead);
        $data = $request->validate([
            'type' => 'required|in:' . implode(',', array_keys(LeadActivity::TYPES)),
            'body' => 'nullable|string|max:1000',
            'follow_up_at' => 'nullable|date',
        ]);

        LeadActivity::create($data + [
            'lead_id' => $lead->id,
            'user_id' => Auth::id(),
        ]);

        return back()->with('success', __('تم إضافة النشاط'));
    }

    /**
     * A scheduled follow-up was done: it stops counting as due
     */
    public function completeActivity(Lead $lead, LeadActivity $activity)
    {
        $this->checkAccess($lead);
        abort_unless($activity->lead_id === $lead->id && $activity->follow_up_at, 404);

        if (!$activity->completed_at) {
            $activity->update(['completed_at' => now()]);
        }

        return back()->with('success', __('تم تسجيل إنجاز المتابعة'));
    }

    /**
     * Contracting: turn the lead into a draft quotation (client details and scope copied over),
     * then open it to add the priced items. A lead converts once; later clicks open the same quote.
     */
    public function convertToQuote(Lead $lead)
    {
        $this->checkAccess($lead);
        abort_unless(\App\Support\FacilityAccess::can(Auth::user(), 'quotes.edit'), 403);

        $quote = \Illuminate\Support\Facades\DB::transaction(function () use ($lead) {
            $locked = Lead::whereKey($lead->id)->lockForUpdate()->first();
            if ($locked->quote_id && ($existing = \App\Models\Quote::where('facility_id', $locked->facility_id)->find($locked->quote_id))) {
                return $existing;
            }
            $scope = collect([$locked->project_type, $locked->location])->filter()->implode(' — ');
            $quote = \App\Models\Quote::create([
                'facility_id' => $locked->facility_id,
                'created_by' => Auth::id(),
                'quote_number' => \App\Support\DocumentNumber::next($locked->facility_id, 'quotes', 'quote_number', 'QT'),
                'title' => $scope !== '' ? $scope . ' — ' . $locked->name : $locked->name,
                'client_name' => $locked->name,
                'client_email' => $locked->email,
                'client_phone' => $locked->phone,
                'status' => \App\Enums\QuoteStatus::Draft->value,
                'notes' => $locked->notes,
                'tax_rate' => \App\Services\TaxService::standardRate((int) $locked->facility_id) / 100,
            ]);
            $locked->update([
                'quote_id' => $quote->id,
                'stage' => in_array($locked->stage, ['new', 'contacted', 'viewing'], true) ? 'negotiation' : $locked->stage,
            ]);
            LeadActivity::create(['lead_id' => $locked->id, 'user_id' => Auth::id(), 'type' => 'note', 'body' => __('تم التحويل إلى عرض سعر') . ' ' . $quote->quote_number]);

            return $quote;
        });

        return redirect()->route('facility.quotes.edit', $quote)->with('success', __('تم إنشاء عرض سعر من العميل المحتمل، أضف البنود والأسعار'));
    }

    /**
     * تقرير العملاء المحتملين
     */
    public function report()
    {
        $facility = $this->facility();
        $leads = Lead::where('facility_id', $facility->id);

        $total = (clone $leads)->count();
        $won = (clone $leads)->where('stage', 'won')->count();
        $lost = (clone $leads)->where('stage', 'lost')->count();
        $byStage = (clone $leads)->selectRaw('stage, COUNT(*) as c')->groupBy('stage')->pluck('c', 'stage');
        // Budgets entered on the leads: what each stage is worth
        $valueByStage = (clone $leads)->selectRaw('stage, COALESCE(SUM(budget), 0) as v')->groupBy('stage')->pluck('v', 'stage')->map(fn ($v) => (float) $v);
        $openValue = $valueByStage->only(Lead::OPEN_STAGES)->sum();
        $wonValue = (float) ($valueByStage['won'] ?? 0);
        $lostReasons = (clone $leads)->where('stage', 'lost')->selectRaw('lost_reason, COUNT(*) as c')->groupBy('lost_reason')->orderByDesc('c')->pluck('c', 'lost_reason');

        $bySource = (clone $leads)
            ->selectRaw("source, COUNT(*) as count, SUM(stage = 'won') as won")
            ->groupBy('source')->get();

        $byUser = (clone $leads)->whereNotNull('assigned_to')
            ->selectRaw("assigned_to, COUNT(*) as count, SUM(stage = 'won') as won")
            ->groupBy('assigned_to')->get();
        $userNames = User::whereIn('id', $byUser->pluck('assigned_to'))->pluck('name', 'id');

        return view('facility.leads.report', compact('total', 'won', 'lost', 'byStage', 'valueByStage', 'openValue', 'wonValue', 'lostReasons', 'bySource', 'byUser', 'userNames'));
    }
}
