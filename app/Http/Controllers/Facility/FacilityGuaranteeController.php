<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\AccountingEntry;
use App\Models\BankGuarantee;
use App\Models\Contract;
use App\Models\Product;
use App\Services\BankGuaranteeService;
use App\Services\ContractingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * سجل الضمانات البنكية: ابتدائي، نهائي، دفعة مقدمة، بديل المحتجز —
 * مع التمديد والتخفيض والإفراج والتسييل، وتنبيه قبل الانتهاء.
 */
class FacilityGuaranteeController extends Controller
{
    public function __construct(private BankGuaranteeService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function guarantee(BankGuarantee $g): BankGuarantee
    {
        abort_unless($g->facility_id === $this->facility()->id, 404);

        return $g;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $q = BankGuarantee::where('facility_id', $facility->id)->with(['translations', 'contract', 'project.translations']);

        if ($request->filled('type') && in_array($request->type, BankGuarantee::TYPES, true)) {
            $q->where('type', $request->type);
        }
        if ($request->filled('product_id')) {
            $q->where('product_id', (int) $request->product_id);
        }
        match ($request->input('status', 'open')) {
            'open' => $q->where('status', 'active'),
            'expiring' => $q->expiringWithin(30),
            'released' => $q->where('status', 'released'),
            'claimed' => $q->where('status', 'claimed'),
            default => null,
        };
        $guarantees = $q->orderByRaw("status = 'active' desc")->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderByDesc('id')->paginate(25)->withQueryString();

        $summary = $this->svc->summary($facility->id);
        $projects = Product::where('facility_id', $facility->id)->projects()->with('translations')->latest('id')->get();
        $contracts = Contract::where('facility_id', $facility->id)->where('contract_type', 'execution')->whereNotIn('status', ['cancelled', 'terminated'])->latest('id')->get();

        // Prefill from the project page ("add guarantee" for a contract / type)
        $prefill = [
            'type' => in_array($request->input('new_type'), BankGuarantee::TYPES, true) ? $request->new_type : null,
            'contract_id' => $request->integer('contract_id') ?: null,
            'product_id' => $request->integer('product_id') ?: null,
        ];
        if ($prefill['type'] && $prefill['contract_id']) {
            $contract = $contracts->firstWhere('id', $prefill['contract_id']);
            $prefill += $this->svc->suggestion($prefill['type'], $contract);
            $prefill['product_id'] = $prefill['product_id'] ?: $contract?->product_id;
        }

        // Advance-payment guarantees vs what is still unrecovered on their contract
        $advanceLeft = $guarantees->getCollection()->where('type', 'advance_payment')->where('status', 'active')->whereNotNull('contract_id')
            ->mapWithKeys(fn ($g) => [$g->id => $g->contract ? app(ContractingService::class)->advanceStatus($g->contract) : null]);

        return view('facility.guarantees.index', compact('guarantees', 'summary', 'projects', 'contracts', 'prefill', 'advanceLeft'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $this->validated($request, $facility->id);
        \App\Support\CustomFields::validate($request, 'bank_guarantee', $facility->id);

        $g = \Illuminate\Support\Facades\DB::transaction(function () use ($facility, $data, $request) {
            $g = $this->svc->create($facility->id, $data);
            if ($request->has('translations')) {
                \App\Support\Translations::sync($g, $request->input('translations'), ['bank_name', 'beneficiary', 'subject', 'notes']);
            }
            \App\Support\CustomFields::save($g, $request->input('cf'));

            return $g;
        });

        return $this->back($request, __('تم تسجيل الضمان') . ' — ' . $this->svc->label($g));
    }

    /** Correct the details of a guarantee (not its money: margin and commission are posted). */
    public function update(Request $request, BankGuarantee $guarantee)
    {
        $g = $this->guarantee($guarantee);
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['bank_name', 'beneficiary', 'subject', 'notes']), [
            'guarantee_number' => 'nullable|string|max:100',
            'tender_reference' => 'nullable|string|max:100',
            'bank_name' => 'required_without:translations|nullable|string|max:255',
            'beneficiary' => 'nullable|string|max:255',
            'subject' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:2000',
            'issue_date' => 'nullable|date',
        ]));
        $g->update(collect($data)->only(['guarantee_number', 'tender_reference', 'issue_date'])->all());
        \App\Support\Translations::syncFromRequest($g, $request, ['bank_name', 'beneficiary', 'subject', 'notes'], 'bank_name');
        \App\Support\CustomFields::validate($request, 'bank_guarantee', $g->facility_id);
        \App\Support\CustomFields::save($g, $request->input('cf'));

        return $this->back($request, __('تم تحديث بيانات الضمان'));
    }

    public function extend(Request $request, BankGuarantee $guarantee)
    {
        $g = $this->guarantee($guarantee);
        $data = $request->validate([
            'expiry_date' => 'required|date',
            'commission' => 'nullable|numeric|min:0',
            'note' => 'nullable|string|max:500',
        ]);
        $this->svc->extend($g, $data['expiry_date'], (float) ($data['commission'] ?? 0), $data['note'] ?? null);

        return $this->back($request, __('تم تمديد الضمان حتى') . ' ' . $data['expiry_date']);
    }

    public function reduce(Request $request, BankGuarantee $guarantee)
    {
        $g = $this->guarantee($guarantee);
        $data = $request->validate(['amount' => 'required|numeric|min:0.01', 'note' => 'nullable|string|max:500']);
        $this->svc->reduce($g, (float) $data['amount'], $data['note'] ?? null);

        return $this->back($request, __('تم تخفيض قيمة الضمان'));
    }

    public function release(Request $request, BankGuarantee $guarantee)
    {
        $g = $this->guarantee($guarantee);
        $request->validate(['note' => 'nullable|string|max:500']);
        // The advance guarantee secures money not yet recovered: warn-free release only once it is all recovered
        if ($g->type === 'advance_payment' && $g->contract && !$request->boolean('force')) {
            $left = app(ContractingService::class)->advanceStatus($g->contract)['outstanding'];
            abort_if($left > 0.004, 422, __('الدفعة المقدمة لم تسترد كاملة بعد') . ' (' . number_format($left, 2) . ' ' . __('ر.س') . '). ' . __('خفض الضمان بدلا من الإفراج، أو أكد الإفراج.'));
        }
        $this->svc->release($g, $request->input('note'));

        return $this->back($request, __('تم الإفراج عن الضمان'));
    }

    public function claim(Request $request, BankGuarantee $guarantee)
    {
        $g = $this->guarantee($guarantee);
        $request->validate(['note' => 'nullable|string|max:500']);
        $this->svc->claim($g, $request->input('note'));

        return $this->back($request, __('تم تسجيل تسييل الضمان وقيد أثره المحاسبي'));
    }

    public function destroy(Request $request, BankGuarantee $guarantee)
    {
        $g = $this->guarantee($guarantee);
        abort_if(AccountingEntry::where('facility_id', $g->facility_id)->where('reference_type', 'bank_guarantee')->where('reference_id', $g->id)->exists(), 422,
            __('الضمان عليه قيود (غطاء أو عمولة). أفرج عنه بدلا من حذفه.'));
        $g->delete();

        return $this->back($request, __('تم حذف الضمان'));
    }

    private function validated(Request $request, int $facilityId): array
    {
        $data = $request->validate(array_merge(\App\Support\Translations::rules(['bank_name', 'beneficiary', 'subject', 'notes']), [
            'type' => ['required', Rule::in(BankGuarantee::TYPES)],
            'bank_name' => 'required_without:translations|nullable|string|max:255',
            'guarantee_number' => 'nullable|string|max:100',
            'beneficiary' => 'nullable|string|max:255',
            'subject' => 'nullable|string|max:500',
            'tender_reference' => 'nullable|string|max:100',
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('facility_id', $facilityId)],
            'contract_id' => ['nullable', 'integer', Rule::exists('contracts', 'id')->where('facility_id', $facilityId)],
            'base_amount' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0|max:100',
            'amount' => 'required|numeric|min:0.01',
            'issue_date' => 'nullable|date',
            'expiry_date' => 'nullable|date|after_or_equal:issue_date',
            'cash_margin' => 'nullable|numeric|min:0',
            'commission' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
        ]));
        // The service needs a bank name for its label even when only translations were sent
        $data['bank_name'] ??= collect($data['translations'] ?? [])->pluck('bank_name')->filter()->first();
        // A guarantee on a contract belongs to that contract's project
        if (!empty($data['contract_id']) && empty($data['product_id'])) {
            $data['product_id'] = Contract::whereKey($data['contract_id'])->value('product_id');
        }

        return $data;
    }

    private function back(Request $request, string $msg)
    {
        $to = $request->input('return_to');
        // Only return to a page of this app
        if ($to && str_starts_with($to, url('/'))) {
            return redirect($to)->with('success', $msg);
        }

        return redirect()->route('facility.guarantees.index')->with('success', $msg);
    }
}
