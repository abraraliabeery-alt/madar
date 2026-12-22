<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\ForeignPayment;
use App\Services\AccountingControlsService;
use App\Services\WithholdingTaxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** المدفوعات لغير المقيمين والاستيراد: ضريبة الاستقطاع، الاحتساب العكسي، وضريبة الجمارك. */
class ForeignPaymentController extends Controller
{
    public function __construct(private WithholdingTaxService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function month(Request $request): string
    {
        $m = (string) $request->input('month', now()->format('Y-m'));

        return preg_match('/^\d{4}-\d{2}$/', $m) ? $m : now()->format('Y-m');
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $month = $this->month($request);
        $return = $this->svc->monthlyReturn($facility->id, $month);
        $payments = ForeignPayment::where('facility_id', $facility->id)->with(['expenseAccount', 'paidFrom', 'journal'])
            ->orderByDesc('payment_date')->orderByDesc('id')->limit(100)->get();
        $expenseAccounts = ChartOfAccount::where('facility_id', $facility->id)->where('is_active', true)
            ->whereIn('account_type', ['expense', 'cost_of_sales', 'asset'])->orderBy('account_code')->get();
        $cashAccounts = app(AccountingControlsService::class)->cashAccounts($facility->id);
        $costCenters = CostCenter::where('facility_id', $facility->id)->where('is_active', true)->orderBy('code')->get();
        $types = WithholdingTaxService::types();
        $rates = WithholdingTaxService::rates($facility->id);

        return view('facility.accounting.foreign-payments', compact('month', 'return', 'payments', 'expenseAccounts', 'cashAccounts', 'costCenters', 'types', 'rates'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'payment_date' => 'required|date',
            'payee_name' => 'required|string|max:255',
            'payee_country' => 'nullable|string|size:2',
            'reference' => 'nullable|string|max:100',
            'payment_type' => ['required', Rule::in(array_keys(WithholdingTaxService::types()))],
            'gross_amount' => 'required|numeric|min:0.01',
            'expense_account_id' => ['required', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'paid_from_account_id' => ['required', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'vat_treatment' => 'required|in:none,reverse_charge,import_customs',
            'vat_base' => 'nullable|numeric|min:0',
            'cost_center_id' => ['nullable', Rule::exists('cost_centers', 'id')->where('facility_id', $facility->id)],
            'notes' => 'nullable|string|max:1000',
        ]);
        try {
            $this->svc->record($facility->id, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.foreign-payments.index', ['month' => substr($data['payment_date'], 0, 7)])->with('success', __('تم تسجيل الدفعة وترحيل قيدها'));
    }

    public function reverse(Request $request, ForeignPayment $payment)
    {
        abort_unless((int) $payment->facility_id === (int) $this->facility()->id, 404);
        try {
            $this->svc->reverse($payment, $request->input('reason'));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('تم عكس الدفعة'));
    }

    public function rates(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(['rates' => 'required|array', 'rates.*' => 'nullable|numeric|min:0|max:100']);
        foreach ($data['rates'] as $type => $pct) {
            if (isset(WithholdingTaxService::types()[$type])) {
                WithholdingTaxService::setRate($facility->id, $type, $pct === null || $pct === '' ? null : round((float) $pct / 100, 4));
            }
        }

        return back()->with('success', __('تم حفظ نسب ضريبة الاستقطاع للشركة'));
    }

    public function settle(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'paid_from_account_id' => ['required', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'date' => 'required|date',
        ]);
        try {
            $this->svc->settle($facility->id, $data['month'], (int) $data['paid_from_account_id'], $data['date']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('تم ترحيل سداد ضريبة الاستقطاع للهيئة'));
    }

    public function export(Request $request)
    {
        $facility = $this->facility();
        $r = $this->svc->monthlyReturn($facility->id, $this->month($request));
        $labels = WithholdingTaxService::labels();

        return response()->streamDownload(function () use ($r, $labels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('إقرار ضريبة الاستقطاع'), $r['month'], __('تاريخ الاستحقاق'), $r['due_date']]);
            fputcsv($out, [__('التاريخ'), __('المستفيد'), __('الدولة'), __('المرجع'), __('نوع الدفعة'), __('النسبة %'), __('المبلغ الإجمالي'), __('ضريبة الاستقطاع')]);
            foreach ($r['payments'] as $p) {
                fputcsv($out, [$p->payment_date->toDateString(), $p->payee_name, $p->payee_country, $p->reference, $labels[$p->payment_type] ?? $p->payment_type,
                    (float) $p->wht_rate * 100, number_format((float) $p->gross_amount, 2, '.', ''), number_format((float) $p->wht_amount, 2, '.', '')]);
            }
            fputcsv($out, []);
            fputcsv($out, [__('الإجمالي حسب النوع')]);
            foreach ($r['by_type'] as $t) {
                fputcsv($out, [$t['label'], $t['rate'] * 100 . '%', $t['count'], number_format($t['gross'], 2, '.', ''), number_format($t['wht'], 2, '.', '')]);
            }
            fputcsv($out, [__('الإجمالي'), '', '', number_format($r['total_gross'], 2, '.', ''), number_format($r['total_wht'], 2, '.', '')]);
            fclose($out);
        }, 'withholding-tax-' . $r['month'] . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
