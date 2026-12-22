<?php

namespace App\Support\DataImport\Entities;

use App\Models\Invoice;
use App\Services\FinancialStatsService;
use App\Support\DataImport\ImportContext;
use App\Support\DataImport\ImportEntity;

/**
 * Unpaid customer invoices or supplier bills carried over from the old system. They are records for
 * collection, aging and later payments only: no journal entry, because their balance is already in the
 * opening balances (receivables 1300 / payables).
 */
class OpenInvoicesEntity extends ImportEntity
{
    public function __construct(private string $kind)   // open_invoices | open_bills
    {
    }

    public function key(): string
    {
        return $this->kind;
    }

    public function label(): string
    {
        return $this->kind === 'open_invoices' ? __('فواتير العملاء المفتوحة') : __('فواتير الموردين المفتوحة');
    }

    private function purchase(): bool
    {
        return $this->kind === 'open_bills';
    }

    public function fields(): array
    {
        return [
            'number' => ['label' => __('رقم الفاتورة'), 'required' => true, 'type' => 'string', 'aliases' => ['invoice number', 'invoice no', 'bill number', 'رقم الفاتورة', 'الرقم'], 'example' => 'INV-2025-0412'],
            'party' => ['label' => $this->purchase() ? __('المورد') : __('العميل'), 'required' => true, 'type' => 'string', 'aliases' => ['customer', 'supplier', 'vendor', 'العميل', 'المورد', 'الاسم'], 'example' => $this->purchase() ? 'مؤسسة الحديد الحديث' : 'شركة البناء المتحدة'],
            'vat_number' => ['label' => __('الرقم الضريبي'), 'required' => false, 'type' => 'string', 'aliases' => ['vat', 'vat number', 'الرقم الضريبي'], 'example' => '310123456700003'],
            'date' => ['label' => __('تاريخ الفاتورة'), 'required' => true, 'type' => 'date', 'aliases' => ['date', 'invoice date', 'التاريخ', 'تاريخ الفاتورة'], 'example' => '2025-11-20'],
            'due_date' => ['label' => __('تاريخ الاستحقاق'), 'required' => false, 'type' => 'date', 'aliases' => ['due date', 'الاستحقاق', 'تاريخ الاستحقاق'], 'example' => '2025-12-20'],
            'total' => ['label' => __('إجمالي الفاتورة شامل الضريبة'), 'required' => true, 'type' => 'number', 'aliases' => ['total', 'amount', 'الإجمالي', 'المبلغ'], 'example' => '115000'],
            'tax_amount' => ['label' => __('منها ضريبة'), 'required' => false, 'type' => 'number', 'aliases' => ['vat amount', 'tax', 'الضريبة'], 'example' => '15000'],
            'paid' => ['label' => __('المدفوع'), 'required' => false, 'type' => 'number', 'aliases' => ['paid', 'المدفوع', 'المسدد'], 'example' => '40000'],
            'notes' => ['label' => __('ملاحظات'), 'required' => false, 'type' => 'string', 'aliases' => ['notes', 'ملاحظات', 'البيان'], 'example' => ''],
        ];
    }

    public function notes(): string
    {
        return __('تسجل الفواتير للمتابعة والتحصيل وأعمار الديون فقط، دون قيد محاسبي، لأن رصيدها داخل في الأرصدة الافتتاحية. سجل التحصيل/السداد بعد ذلك كالمعتاد.');
    }

    public function validate(array $rows, ImportContext $ctx): array
    {
        $existing = Invoice::withTrashed()->where('facility_id', $ctx->fid())->pluck('invoice_number')->map(fn ($v) => mb_strtolower((string) $v))->flip();
        $errors = [];
        foreach ($rows as $n => $r) {
            if ($r['number'] !== null && isset($existing[mb_strtolower($r['number'])])) {
                $errors[$n][] = __('رقم الفاتورة :v مستخدم.', ['v' => $r['number']]);
            }
            $total = (float) $r['total'];
            if ($r['total'] !== null && $total <= 0) {
                $errors[$n][] = __('الإجمالي أكبر من صفر.');
            }
            if ((float) ($r['tax_amount'] ?? 0) < 0 || (float) ($r['tax_amount'] ?? 0) >= $total && $total > 0) {
                $errors[$n][] = __('الضريبة بين صفر والإجمالي.');
            }
            $paid = (float) ($r['paid'] ?? 0);
            if ($paid < 0 || $paid >= $total && $total > 0) {
                $errors[$n][] = __('الفاتورة مسددة بالكامل أو المدفوع سالب؛ استورد المفتوح فقط.');
            }
            if ($r['due_date'] !== null && $r['date'] !== null && $r['due_date'] < $r['date']) {
                $errors[$n][] = __('الاستحقاق قبل تاريخ الفاتورة.');
            }
            if ($r['vat_number'] !== null && !preg_match('/^3\d{13}3$/', $r['vat_number'])) {
                $errors[$n][] = __('الرقم الضريبي 15 رقما يبدأ وينتهي بـ 3.');
            }
        }

        return self::merge($errors, $this->duplicatesInFile($rows, 'number', __('رقم الفاتورة')));
    }

    public function commit(array $rows, ImportContext $ctx): array
    {
        $sum = 0;
        foreach ($rows as $r) {
            $total = round((float) $r['total'], 2);
            $tax = round((float) ($r['tax_amount'] ?? 0), 2);
            $paid = round((float) ($r['paid'] ?? 0), 2);
            $due = $r['due_date'] ?? $r['date'];
            $inv = new Invoice();
            $inv->forceFill([
                'facility_id' => $ctx->fid(), 'created_by' => $ctx->user->id,
                'invoice_number' => $r['number'],
                'invoice_type' => $this->purchase() ? FinancialStatsService::PURCHASE_TYPE : 'sale',
                'invoice_kind' => 'standard',
                'buyer_name' => $r['party'], 'buyer_vat_number' => $r['vat_number'],
                'amount' => $total, 'tax_amount' => $tax, 'tax_rate' => $total - $tax > 0 ? min(9.9999, round($tax / ($total - $tax), 4)) : 0,   // stored as a fraction (0.15)
                'net_amount' => $total, 'paid_amount' => $paid, 'remaining_amount' => round($total - $paid, 2),
                'due_date' => $due, 'status' => $due < now()->toDateString() ? 'overdue' : 'sent',
                'notes' => trim(__('رصيد افتتاحي مرحل') . ($r['notes'] ? ' — ' . $r['notes'] : '')),
                'created_at' => $r['date'] . ' 00:00:00',
            ]);
            $inv->saveQuietly();   // no numbering / posting hooks: the number and the balance come from the old system
            $ctx->track('invoices', $inv->id);
            $sum += $total - $paid;
        }

        return ['created' => count($rows), 'open_total' => round($sum, 2)];
    }
}
