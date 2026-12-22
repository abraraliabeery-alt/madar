<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Services\JournalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** قيود اليومية: القيد اليدوي متعدد الأسطر، الترحيل، العكس، وتقرير سلامة القيود. */
class JournalEntryController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function own(JournalEntry $journal): JournalEntry
    {
        abort_unless((int) $journal->facility_id === (int) $this->facility()->id, 404);

        return $journal;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $journals = JournalEntry::where('facility_id', $facility->id)
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->source, fn ($q, $s) => $q->where('source', $s))
            ->when($request->from, fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('description', 'like', "%{$t}%")))
            ->orderByDesc('entry_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('facility.accounting.journals.index', compact('journals'));
    }

    public function create()
    {
        return $this->form(null);
    }

    public function edit(JournalEntry $journal)
    {
        $this->own($journal);
        abort_if($journal->status !== 'draft', 422, __('القيد مرحل ولا يعدل'));

        return $this->form($journal);
    }

    private function form(?JournalEntry $journal)
    {
        $facility = $this->facility();
        $accounts = ChartOfAccount::where('facility_id', $facility->id)->where('is_active', true)->orderBy('account_code')->get();
        $costCenters = CostCenter::where('facility_id', $facility->id)->where('is_active', true)->with('translations')->orderBy('code')->get();

        return view('facility.accounting.journals.form', compact('journal', 'accounts', 'costCenters'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'entry_date' => 'required|date',
            'description' => 'required|string|max:500',
            'cost_center_id' => 'nullable|integer',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'nullable|integer',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.cost_center_id' => 'nullable|integer',
            'lines.*.description' => 'nullable|string|max:255',
        ]);
        $facilityId = $this->facility()->id;
        $centers = CostCenter::where('facility_id', $facilityId)->pluck('id')->all();
        $data['cost_center_id'] = in_array((int) ($data['cost_center_id'] ?? 0), $centers, true) ? (int) $data['cost_center_id'] : null;
        $data['lines'] = array_values(array_filter(array_map(function ($l) use ($centers) {
            if (empty($l['account_id'])) {
                return null;
            }
            $l['cost_center_id'] = in_array((int) ($l['cost_center_id'] ?? 0), $centers, true) ? (int) $l['cost_center_id'] : null;

            return $l;
        }, $data['lines'])));

        return $data;
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        try {
            if ($request->input('action') === 'post') {
                // An unbalanced journal is refused before anything is saved
                JournalService::assertBalanced(JournalService::normalizeLines($this->facility()->id, $data['lines']));
            }
            $journal = JournalService::saveDraft($this->facility()->id, $data);
            if ($request->input('action') === 'post') {
                $journal = JournalService::postDraft($journal);

                return redirect()->route('facility.accounting.journals.show', $journal)->with('success', __('تم ترحيل القيد') . ' ' . $journal->number);
            }
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.journals.show', $journal)->with('success', __('تم حفظ القيد كمسودة'));
    }

    public function update(Request $request, JournalEntry $journal)
    {
        $this->own($journal);
        $data = $this->validated($request);
        try {
            $journal = JournalService::saveDraft($this->facility()->id, $data, $journal);
            if ($request->input('action') === 'post') {
                $journal = JournalService::postDraft($journal);

                return redirect()->route('facility.accounting.journals.show', $journal)->with('success', __('تم ترحيل القيد') . ' ' . $journal->number);
            }
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.journals.show', $journal)->with('success', __('تم حفظ القيد كمسودة'));
    }

    public function show(JournalEntry $journal)
    {
        $this->own($journal);
        $journal->load(['lines.account', 'lines.costCenter.translations', 'createdBy', 'reversalOf', 'reversedBy']);
        $draftAccounts = $journal->status === 'draft'
            ? ChartOfAccount::whereIn('id', collect($journal->draft_lines)->pluck('account_id'))->get()->keyBy('id')
            : collect();

        return view('facility.accounting.journals.show', compact('journal', 'draftAccounts'));
    }

    public function post(JournalEntry $journal)
    {
        $this->own($journal);
        try {
            $journal = JournalService::postDraft($journal);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('تم ترحيل القيد') . ' ' . $journal->number);
    }

    public function destroy(JournalEntry $journal)
    {
        $this->own($journal);
        abort_if($journal->status !== 'draft', 422, __('القيد المرحل لا يحذف — اعكسه بدلا من ذلك'));
        $journal->delete();

        return redirect()->route('facility.accounting.journals.index')->with('success', __('تم حذف المسودة'));
    }

    public function reverse(Request $request, JournalEntry $journal)
    {
        $this->own($journal);
        $data = $request->validate(['reason' => 'nullable|string|max:255', 'date' => 'nullable|date']);
        try {
            $reversal = JournalService::reverse($journal, $data['reason'] ?? null, $data['date'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.journals.show', $reversal)->with('success', __('تم عكس القيد بقيد') . ' ' . $reversal->number);
    }

    public function integrity()
    {
        $report = JournalService::integrity($this->facility()->id);

        return view('facility.accounting.journals.integrity', compact('report'));
    }
}
