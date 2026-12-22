<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Support\PostingAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** ربط الحسابات: يختار كل شركة الحساب الذي يذهب إليه كل ترحيل آلي، وحسابات النقدية والبنوك. */
class PostingAccountController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    public function index()
    {
        $facility = $this->facility();
        $accounts = ChartOfAccount::where('facility_id', $facility->id)->where('is_active', true)->orderBy('account_code')->get();
        $map = PostingAccounts::mapFor($facility->id);
        $rows = collect(PostingAccounts::PURPOSES)->map(function ($p, $key) use ($accounts, $map) {
            [$code, $ar, $en, $types, $group] = $p;
            $default = $accounts->firstWhere('account_code', $code);

            return (object) [
                'key' => $key, 'code' => $code, 'label' => $ar, 'group' => $group,
                'options' => $accounts->whereIn('account_type', $types)->values(),
                'mapped_id' => $map[$code] ?? null, 'default' => $default,
            ];
        })->groupBy('group');
        $cashChosen = PostingAccounts::cashAccountIds($facility->id);
        $cashCurrent = app(\App\Services\AccountingControlsService::class)->cashAccounts($facility->id)->pluck('id')->all();
        $assetAccounts = $accounts->where('account_type', 'asset')->values();

        $hasClosedYears = \App\Models\FiscalYear::where('facility_id', $facility->id)->where('status', 'closed')->exists();

        return view('facility.accounting.posting-accounts', compact('facility', 'rows', 'cashChosen', 'cashCurrent', 'assetAccounts', 'hasClosedYears'));
    }

    public function update(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'map' => 'nullable|array',
            'map.*' => ['nullable', 'integer', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'cash_accounts' => 'nullable|array',
            'cash_accounts.*' => ['integer', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)->where('account_type', 'asset')],
            'cash_mode' => 'nullable|in:pattern,list',
            'accounting_framework' => 'nullable|in:ifrs_full,ifrs_sme',
            'fiscal_year_start_month' => 'nullable|integer|min:1|max:12',
        ]);

        $errors = [];
        // Company accounting settings
        if (!empty($data['accounting_framework'])) {
            $facility->update(['accounting_framework' => $data['accounting_framework']]);
        }
        if (!empty($data['fiscal_year_start_month']) && (int) $data['fiscal_year_start_month'] !== $facility->fiscalYearStartMonth()) {
            // Moving the year start after a year was closed would re-cut years already closed
            if (\App\Models\FiscalYear::where('facility_id', $facility->id)->where('status', 'closed')->exists()) {
                $errors['fiscal_year_start_month'] = __('لا يمكن تغيير بداية السنة المالية بعد إقفال سنة. أعد فتح السنوات المقفلة أولا.');
            } else {
                $facility->update(['fiscal_year_start_month' => (int) $data['fiscal_year_start_month']]);
            }
        }
        foreach ((array) ($data['map'] ?? []) as $purpose => $accountId) {
            if (!isset(PostingAccounts::PURPOSES[$purpose])) {
                continue;
            }
            [$code, $label, , $types] = PostingAccounts::PURPOSES[$purpose];
            if (!$accountId) {
                PostingAccounts::set($facility->id, $purpose, null);
                continue;
            }
            $account = ChartOfAccount::where('facility_id', $facility->id)->findOrFail($accountId);
            if (!in_array($account->account_type, $types, true)) {
                $errors["map.$purpose"] = __('نوع الحساب لا يناسب') . ' ' . $label;
                continue;
            }
            // Mapping a purpose to its own default account is the same as no mapping
            PostingAccounts::set($facility->id, $purpose, $account->account_code === $code ? null : $account->id);
        }

        if (($data['cash_mode'] ?? null) === 'pattern') {
            PostingAccounts::setCashAccounts($facility->id, []);
        } elseif (($data['cash_mode'] ?? null) === 'list') {
            if (empty($data['cash_accounts'])) {
                $errors['cash_accounts'] = __('اختر حساب نقدية أو بنك واحدا على الأقل');
            } else {
                PostingAccounts::setCashAccounts($facility->id, $data['cash_accounts']);
            }
        }

        if ($errors) {
            return back()->withErrors($errors)->with('error', __('بعض الروابط لم تحفظ'));
        }

        return redirect()->route('facility.accounting.posting-accounts.index')->with('success', __('تم حفظ ربط الحسابات. القيود القادمة ترحل للحسابات المختارة، والقيود السابقة تبقى كما هي.'));
    }
}
