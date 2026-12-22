<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Services\FiscalYearService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** السنوات المالية: الإقفال السنوي، إعادة الفتح، الأرصدة المرحلة، والأرصدة الافتتاحية. */
class FiscalYearController extends Controller
{
    public function __construct(private FiscalYearService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        FiscalYearService::ensureAccounts($facility->id);
        $years = $this->svc->years($facility->id);
        $selected = (int) ($request->year ?: ($years->firstWhere('closed', false)->year ?? FiscalYearService::yearOf(now(), $facility->id)));
        $pl = $this->svc->profitAndLoss($facility->id, $selected);
        $carry = $this->svc->carryForward($facility->id, $selected);
        $accounts = ChartOfAccount::where('facility_id', $facility->id)->where('is_active', true)->orderBy('account_code')->get();

        return view('facility.accounting.fiscal-years', compact('years', 'selected', 'pl', 'carry', 'accounts'));
    }

    public function close(int $year)
    {
        try {
            $fy = $this->svc->close($this->facility()->id, $year);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.fiscal-years.index', ['year' => $year])
            ->with('success', __('تم إقفال السنة المالية') . ' ' . $year . ' — ' . __('صافي الربح') . ': ' . number_format((float) $fy->net_profit, 2));
    }

    public function reopen(int $year)
    {
        try {
            $this->svc->reopen($this->facility()->id, $year);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('تمت إعادة فتح السنة المالية') . ' ' . $year);
    }

    public function openingBalances(Request $request)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'lines' => 'required|array|min:1',
            'lines.*.account_id' => 'nullable|integer',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
        ]);
        $lines = array_values(array_filter($data['lines'], fn ($l) => !empty($l['account_id'])));
        try {
            $journal = $this->svc->postOpeningBalances($this->facility()->id, $data['date'], $lines, $request->boolean('balance_to_equity', true));
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.journals.show', $journal)->with('success', __('تم ترحيل الأرصدة الافتتاحية'));
    }
}
