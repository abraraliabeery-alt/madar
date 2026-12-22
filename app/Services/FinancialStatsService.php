<?php

namespace App\Services;

use App\Models\Facility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Single source of truth for facility money figures.
 *
 * Splits books into two ledgers:
 *  - AR (ذمم مدينة): invoices issued TO owners/clients — everything except invoice_type='purchase'
 *  - AP (ذمم دائنة): vendor bills from procurement — invoice_type='purchase'
 *
 * Payments inherit their ledger from the invoice they settle.
 */
class FinancialStatsService
{
    public const PURCHASE_TYPE = 'purchase';

    /** Invoices issued to clients (revenue side). */
    public static function arInvoices(Facility $facility): Builder|HasMany
    {
        return $facility->invoices()->where('invoice_type', '!=', self::PURCHASE_TYPE);
    }

    /** Vendor bills (expense side). */
    public static function apInvoices(Facility $facility): Builder|HasMany
    {
        return $facility->invoices()->where('invoice_type', self::PURCHASE_TYPE);
    }

    /** Payments collected on AR invoices. */
    public static function arPayments(Facility $facility): Builder|HasMany
    {
        return $facility->payments()
            ->whereIn('payments.invoice_id', function ($q) use ($facility) {
                $q->select('id')->from('invoices')
                    ->where('facility_id', $facility->id)
                    ->where('invoice_type', '!=', self::PURCHASE_TYPE);
            });
    }

    /** Payments made to vendors on AP invoices. */
    public static function apPayments(Facility $facility): Builder|HasMany
    {
        return $facility->payments()
            ->whereIn('payments.invoice_id', function ($q) use ($facility) {
                $q->select('id')->from('invoices')
                    ->where('facility_id', $facility->id)
                    ->where('invoice_type', self::PURCHASE_TYPE);
            });
    }

    /**
     * Unified summary — every dashboard/report should consume this
     * so all pages agree on the same numbers.
     */
    public static function summary(Facility $facility): array
    {
        $ar = self::arInvoices($facility);
        $ap = self::apInvoices($facility);

        $invoicedAr = (float) (clone $ar)->sum('net_amount');
        $collectedAr = (float) self::arPayments($facility)->where('status', 'confirmed')->sum('amount');
        $receivables = (float) (clone $ar)->whereNotIn('status', ['draft', 'paid', 'cancelled'])->sum('remaining_amount');

        $invoicedAp = (float) (clone $ap)->sum('net_amount');
        $paidAp = (float) self::apPayments($facility)->where('status', 'confirmed')->sum('amount');
        $payables = (float) (clone $ap)->whereNotIn('status', ['draft', 'paid', 'cancelled'])->sum('remaining_amount');

        return [
            'invoiced' => $invoicedAr,
            'collected' => $collectedAr,
            'receivables' => $receivables,
            'billed_to_vendors' => $invoicedAp,
            'paid_to_vendors' => $paidAp,
            'payables' => $payables,
            'net_position' => $collectedAr - $paidAp,
        ];
    }

    /** Monthly collected (AR) revenue for a given month. */
    public static function monthlyRevenue(Facility $facility, int $year, int $month): float
    {
        return (float) self::arPayments($facility)
            ->where('status', 'confirmed')
            ->whereYear('payment_date', $year)
            ->whereMonth('payment_date', $month)
            ->sum('amount');
    }
}
