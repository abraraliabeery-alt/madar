<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\AccountingEntry;
use App\Models\BankReconciliation;
use App\Models\ChartOfAccount;
use App\Models\Payment;
use App\Models\Product;
use App\Models\VatReturn;
use App\Models\Voucher;
use App\Services\AccountingControlsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** التسوية البنكية، سندات القبض والصرف، وإقرار ضريبة القيمة المضافة. */
class AccountingControlsController extends Controller
{
    public function __construct(private AccountingControlsService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function own($model)
    {
        abort_unless($model->facility_id === $this->facility()->id, 404);

        return $model;
    }

    // ================================================================= bank reconciliation

    public function reconciliations()
    {
        $facility = $this->facility();
        $accounts = $this->svc->cashAccounts($facility->id)->map(function ($a) {
            $last = BankReconciliation::where('account_id', $a->id)->where('status', 'completed')->latest('statement_date')->first();

            return (object) [
                'account' => $a,
                'book' => $this->svc->bookBalance($a, now()),
                'reconciled' => $this->svc->reconciledBalance($a),
                'pending' => AccountingEntry::where('account_id', $a->id)->whereNull('reconciled_at')->count(),
                'last' => $last,
                'draft' => BankReconciliation::where('account_id', $a->id)->where('status', 'draft')->first(),
            ];
        });
        $history = BankReconciliation::where('facility_id', $facility->id)->with('account')->latest('statement_date')->take(20)->get();

        return view('facility.accounting.controls.reconciliations', compact('accounts', 'history'));
    }

    public function startReconciliation(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'account_id' => ['required', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'statement_date' => 'required|date',
            'statement_balance' => 'required|numeric',
        ]);
        $rec = $this->svc->startReconciliation(ChartOfAccount::findOrFail($data['account_id']), $data['statement_date'], (float) $data['statement_balance']);

        return redirect()->route('facility.accounting.reconciliations.show', $rec);
    }

    public function showReconciliation(BankReconciliation $reconciliation)
    {
        $rec = $this->own($reconciliation)->load('account');
        $entries = $rec->status === 'draft' ? $this->svc->unreconciled($rec) : $rec->entries()->orderBy('entry_date')->get()->each(fn ($e) => $e->signed_amount = ($e->entry_type === 'debit' ? 1 : -1) * (float) $e->amount);
        $reconciledBase = $this->svc->reconciledBalance($rec->account);

        return view('facility.accounting.controls.reconciliation', compact('rec', 'entries', 'reconciledBase'));
    }

    public function completeReconciliation(Request $request, BankReconciliation $reconciliation)
    {
        $rec = $this->own($reconciliation);
        $ids = array_map('intval', (array) $request->input('entry_ids', []));
        $this->svc->completeReconciliation($rec, $ids);

        return redirect()->route('facility.accounting.reconciliations.index')->with('success', __('تمت التسوية البنكية بنجاح'));
    }

    public function adjustReconciliation(Request $request, BankReconciliation $reconciliation)
    {
        $rec = $this->own($reconciliation);
        abort_if($rec->status !== 'draft', 422, __('التسوية مكتملة من قبل'));
        $data = $request->validate([
            'type' => 'required|in:charges,interest',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'nullable|string|max:255',
        ]);
        $this->svc->postBankAdjustment($rec, $data['type'], (float) $data['amount'], $data['description'] ?: ($data['type'] === 'interest' ? __('فوائد بنكية') : __('رسوم بنكية')));

        return back()->with('success', __('تم تسجيل القيد — حدده من القائمة'));
    }

    public function destroyReconciliation(BankReconciliation $reconciliation)
    {
        $rec = $this->own($reconciliation);
        abort_if($rec->status !== 'draft', 422, __('ما يمكن حذف تسوية مكتملة'));
        $rec->delete();

        return redirect()->route('facility.accounting.reconciliations.index')->with('success', __('تم حذف مسودة التسوية'));
    }

    // ================================================================= vouchers

    public function vouchers(Request $request)
    {
        $facility = $this->facility();
        $kind = in_array($request->input('kind'), ['receipt', 'payment'], true) ? $request->input('kind') : null;
        $vouchers = Voucher::where('facility_id', $facility->id)
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%' . $request->q . '%')
                ->orWhereHas('translations', fn ($t) => $t->where('party_name', 'like', '%' . $request->q . '%'))))
            ->with(['translations', 'cashAccount', 'counterAccount'])
            ->orderByDesc('voucher_date')->orderByDesc('id')->paginate(25)->withQueryString();

        $cashAccounts = $this->svc->cashAccounts($facility->id);
        $counterAccounts = ChartOfAccount::where('facility_id', $facility->id)->where('is_active', true)
            ->whereNotIn('id', $cashAccounts->pluck('id'))->where('account_code', 'not like', '%000')->orderBy('account_code')->get();
        $projects = Product::where('facility_id', $facility->id)->projects()->with('translations')->latest()->take(100)->get();
        $unvouchered = Payment::where('facility_id', $facility->id)->where('status', 'confirmed')
            ->whereNotIn('id', Voucher::whereNotNull('payment_id')->select('payment_id'))->count();

        $bills = \App\Support\FacilityAccess::can(Auth::user(), 'payments.edit')
            ? $this->svc->openCertificateBills($facility->id)->orderBy('due_date')->get(['id', 'invoice_number', 'remaining_amount'])
            : collect();

        return view('facility.accounting.controls.vouchers', compact('vouchers', 'kind', 'cashAccounts', 'counterAccounts', 'projects', 'unvouchered', 'bills'));
    }

    public function storeVoucher(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(\App\Support\Translations::rules(['party_name', 'description']) + [
            'kind' => 'required|in:receipt,payment',
            'voucher_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'method' => ['required', Rule::in(Voucher::METHODS)],
            'reference' => 'nullable|string|max:100',
            'cash_account_id' => ['required', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'invoice_id' => 'nullable|integer|min:1|prohibited_unless:kind,payment',
            'expected_balance' => 'nullable|required_with:invoice_id|numeric|min:0.01',
            'counter_account_id' => ['required_without:invoice_id', 'nullable', 'different:cash_account_id', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'party_name' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('facility_id', $facility->id)],
        ]);
        $data['party_name'] ??= collect($data['translations'] ?? [])->pluck('party_name')->filter()->first();
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        if (!empty($data['invoice_id'])) {
            abort_unless(\App\Support\FacilityAccess::can(Auth::user(), 'payments.edit'), 403);
            $bill = $this->svc->openCertificateBills($facility->id)->find($data['invoice_id']);
            if (!$bill || (float) $data['amount'] > (float) $bill->remaining_amount
                || (float) $data['expected_balance'] !== (float) $bill->remaining_amount
                || round((float) $data['amount'], 2) !== (float) $data['amount']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice_id' => __('راجع المبلغ والرصيد الحالي للفاتورة.')]);
            }
            if ($held = \App\Support\ApprovalChain::gate('supplier_payment', (float) $data['amount'], $bill,
                'voucher.settle', [], $data, $bill->invoice_number . ' — ' . $data['party_name'])) {
                return $held;
            }
        }
        $voucher = $this->svc->createVoucher($facility->id, $data);
        \App\Support\Translations::sync($voucher, $request->input('translations'), ['party_name', 'description']);

        return redirect()->route('facility.accounting.vouchers.show', $voucher)->with('success', __('تم إصدار السند') . ' ' . $voucher->number);
    }

    public function showVoucher(Voucher $voucher)
    {
        $voucher = $this->own($voucher)->load(['translations', 'cashAccount', 'counterAccount', 'invoice', 'project.translations', 'creator']);
        $facility = $this->facility();

        return view('facility.accounting.controls.voucher', compact('voucher', 'facility'));
    }

    public function voidVoucher(Voucher $voucher)
    {
        $this->svc->voidVoucher($this->own($voucher));

        return back()->with('success', __('تم إلغاء السند وعكس قيوده — رقمه يبقى في التسلسل'));
    }

    /** Receipt voucher for a confirmed payment (created once, then reused). */
    public function paymentVoucher(Payment $payment)
    {
        $this->own($payment);
        abort_unless($payment->getRawOriginal('status') === 'confirmed', 422, __('السند يصدر للدفعات المؤكدة فقط'));

        return redirect()->route('facility.accounting.vouchers.show', $this->svc->voucherForPayment($payment));
    }

    /** Issue receipt vouchers for every confirmed payment that has none yet. */
    public function backfillVouchers()
    {
        $facility = $this->facility();
        $n = 0;
        Payment::where('facility_id', $facility->id)->where('status', 'confirmed')
            ->whereNotIn('id', Voucher::whereNotNull('payment_id')->select('payment_id'))
            ->orderBy('payment_date')->orderBy('id')->get()
            ->each(function ($p) use (&$n) { $this->svc->voucherForPayment($p); $n++; });

        return back()->with('success', __('تم إصدار سندات للدفعات') . ': ' . $n);
    }

    // ================================================================= VAT return

    private function vatPeriod(Request $request): array
    {
        if ($request->filled('from') && $request->filled('to')) {
            return [Carbon::parse($request->from)->toDateString(), Carbon::parse($request->to)->toDateString()];
        }
        $q = now()->subQuarter();

        return [$q->copy()->firstOfQuarter()->toDateString(), $q->copy()->lastOfQuarter()->toDateString()];
    }

    public function vat(Request $request)
    {
        $facility = $this->facility();
        [$from, $to] = $this->vatPeriod($request);
        $r = $this->svc->vatReturn($facility->id, $from, $to);
        // A filed return shows the figures as they were filed, not a fresh recalculation
        if ($r['filed']) {
            $r = array_merge($r, $r['filed']->figures, ['filed' => $r['filed']]);
        }
        $presets = collect(range(0, 5))->map(function ($i) {
            $q = now()->subQuarters($i);

            return ['from' => $q->copy()->firstOfQuarter()->toDateString(), 'to' => $q->copy()->lastOfQuarter()->toDateString(), 'label' => 'Q' . $q->quarter . ' ' . $q->year];
        });
        $filed = VatReturn::where('facility_id', $facility->id)->latest('period_to')->take(12)->get();

        return view('facility.accounting.controls.vat', compact('r', 'presets', 'filed', 'facility'));
    }

    public function fileVat(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from', 'zatca_reference' => 'nullable|string|max:100']);
        $this->svc->fileVatReturn($facility->id, $data['from'], $data['to'], $data['zatca_reference'] ?? null);

        return redirect()->route('facility.accounting.vat', ['from' => $data['from'], 'to' => $data['to']])->with('success', __('تم تسجيل الإقرار كمقدم'));
    }

    public function exportVat(Request $request)
    {
        $facility = $this->facility();
        [$from, $to] = $this->vatPeriod($request);
        $r = $this->svc->vatReturn($facility->id, $from, $to);
        $labels = self::vatBoxLabels();
        $rows = [[__('الخانة'), __('البيان'), __('المبلغ (ر.س)'), __('التعديل (ر.س)'), __('ضريبة القيمة المضافة (ر.س)')]];
        foreach ($r['boxes'] as $n => $b) {
            $rows[] = [$n, $labels[$n] ?? '', $b['amount'], $b['adjustment'], $b['vat']];
        }
        $rows[] = [13, __('إجمالي ضريبة القيمة المضافة المستحقة للفترة الحالية'), '', '', $r['box13']];
        $rows[] = [14, __('تصحيحات من الفترات السابقة'), '', '', $r['box14']];
        $rows[] = [15, __('ضريبة القيمة المضافة المرحلة من الفترة السابقة'), '', '', $r['box15']];
        $rows[] = ['', __('صافي الضريبة المستحقة (أو المستردة)'), '', '', $r['net_due']];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "vat-return-{$r['from']}-{$r['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function vatBoxLabels(): array
    {
        return [
            1 => __('المبيعات الخاضعة للنسبة الأساسية'),
            2 => __('المبيعات للمواطنين (الخدمات الصحية الخاصة / التعليم الأهلي)'),
            3 => __('المبيعات المحلية الخاضعة للنسبة الصفرية'),
            4 => __('الصادرات'),
            5 => __('المبيعات المعفاة'),
            6 => __('إجمالي المبيعات'),
            7 => __('المشتريات الخاضعة للنسبة الأساسية'),
            8 => __('الاستيرادات الخاضعة للنسبة الأساسية المدفوعة في الجمارك'),
            9 => __('الاستيرادات الخاضعة للضريبة بآلية الاحتساب العكسي'),
            10 => __('المشتريات الخاضعة للنسبة الصفرية'),
            11 => __('المشتريات المعفاة'),
            12 => __('إجمالي المشتريات'),
        ];
    }
}
