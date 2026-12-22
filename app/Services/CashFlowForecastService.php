<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\PurchaseOrder;
use App\Models\Subcontract;
use Carbon\Carbon;

/**
 * Expected cash flow by month (التدفق النقدي المتوقع), starting from today's cash and bank balance.
 *
 * In:  open customer invoices on their due dates (overdue ones in the first month), and each
 *      active project's unbilled contract value spread evenly to its end date, less retention,
 *      plus VAT, collected a month after it is certified; retention due back after the defects period.
 * Out: open supplier bills on their due dates, purchase orders not yet billed, the remaining value
 *      of subcontracts to their end dates, the rest of each project's budget (materials, equipment,
 *      other) to its end date, and the monthly payroll of active employees.
 */
class CashFlowForecastService
{
    public const VAT = 0.15;

    public function __construct(private ProjectCostService $costs, private ContractingService $contracting)
    {
    }

    public function forecast(int $facilityId, int $months = 6, int $collectionLagMonths = 1, int $defectsMonths = 12): array
    {
        $start = today()->startOfMonth();
        $keys = collect(range(0, $months - 1))->map(fn ($i) => $start->copy()->addMonths($i)->format('Y-m'))->all();
        $lines = [];
        $put = function (string $line, $date, float $amount) use (&$lines, $keys) {
            if (abs($amount) < 0.005) {
                return;
            }
            $key = Carbon::parse($date)->format('Y-m');
            if ($key < $keys[0]) {
                $key = $keys[0];              // overdue: expected now
            }
            if (!in_array($key, $keys, true)) {
                return;                       // beyond the horizon
            }
            $lines[$line][$key] = ($lines[$line][$key] ?? 0) + $amount;
        };

        // ---------------------------------------------------------------- opening cash
        $opening = 0.0;
        foreach (app(AccountingControlsService::class)->cashAccounts($facilityId) as $acc) {
            $dr = (float) AccountingEntry::where('account_id', $acc->id)->where('entry_type', 'debit')->sum('amount');
            $cr = (float) AccountingEntry::where('account_id', $acc->id)->where('entry_type', 'credit')->sum('amount');
            $opening += (float) $acc->opening_balance + $dr - $cr;
        }

        // ---------------------------------------------------------------- receivables / payables already invoiced
        Invoice::where('facility_id', $facilityId)->whereNotIn('status', ['draft', 'cancelled', 'paid'])
            ->where('remaining_amount', '>', 0)->get()
            ->each(function ($inv) use ($put) {
                $due = $inv->due_date ?? now();
                if ($inv->invoice_type === 'purchase') {
                    $put('out_payables', $due, -(float) $inv->remaining_amount);
                } else {
                    $put('in_receivables', $due, (float) $inv->remaining_amount);
                }
            });

        // Purchase orders issued but not billed yet (billing → payable above)
        PurchaseOrder::where('facility_id', $facilityId)->where('status', 'sent')->get()
            ->each(fn ($po) => $put('out_purchase_orders', $po->due_date ?? now()->addMonth(), -(float) $po->total));

        // ---------------------------------------------------------------- projects
        $projects = Product::where('facility_id', $facilityId)->projects()
            ->whereHas('contracts', fn ($q) => $q->where('facility_id', $facilityId)->whereNotIn('status', ['draft', 'cancelled', 'terminated', 'completed', 'expired']))
            ->with('translations')->get();
        $projectRows = [];
        foreach ($projects as $project) {
            $end = $this->projectEnd($project);
            $value = $this->costs->contractValue($project);
            $certified = (float) PaymentCertificate::where('product_id', $project->id)->where('party', 'client')->where('kind', 'progress')
                ->where('status', 'approved')->sum('gross_this');
            $billedOther = app(RevenueRecognitionService::class)->billedToDate($project) - $certified;
            $unbilled = max(0, $value - $certified - max(0, $billedOther));
            $retentionRate = (float) (PaymentCertificate::where('product_id', $project->id)->where('party', 'client')->latest('id')->value('retention_rate') ?? 0) / 100;

            $inflow = $this->spread($unbilled * (1 - $retentionRate) * (1 + self::VAT), $end, $collectionLagMonths);
            foreach ($inflow as $k => $v) {
                $put('in_projects', $k . '-01', $v);
            }
            // Retention comes back after the defects liability period
            $retentionAll = $this->contracting->retentionHeld($project->id, 'client') + $unbilled * $retentionRate;
            $put('in_retention', $end->copy()->addMonths($defectsMonths), $retentionAll * (1 + self::VAT));

            // Remaining subcontract value to its end date (less the subcontractor's retention)
            $subOut = 0.0;
            Subcontract::where('product_id', $project->id)->whereNotIn('status', ['completed', 'terminated', 'cancelled'])->get()
                ->each(function ($sub) use (&$subOut, $put, $end) {
                    $done = (float) PaymentCertificate::where('subcontract_id', $sub->id)->where('kind', 'progress')->where('status', 'approved')->sum('gross_this');
                    $left = max(0, (float) $sub->value - $done) * (1 - (float) $sub->retention_rate / 100) * (1 + self::VAT);
                    $subOut += $left;
                    foreach ($this->spread($left, $sub->end_date ? Carbon::parse($sub->end_date) : $end, 1) as $k => $v) {
                        $put('out_subcontracts', $k . '-01', -$v);
                    }
                });

            // The rest of the budget (labour is paid through payroll, subcontracts above)
            $report = $this->costs->report($project);
            $remaining = 0.0;
            foreach (['materials', 'equipment', 'other'] as $t) {
                $remaining += max(0, $report['totals']['budget'][$t] - $report['totals']['actual'][$t]);
            }
            $openPo = (float) PurchaseOrder::where('product_id', $project->id)->where('status', 'sent')->sum('subtotal');
            $remaining = max(0, $remaining - $openPo) * (1 + self::VAT);
            foreach ($this->spread($remaining, $end, 0) as $k => $v) {
                $put('out_project_costs', $k . '-01', -$v);
            }
            $projectRows[] = ['project' => $project, 'end' => $end, 'unbilled' => round($unbilled, 2), 'remaining_cost' => round($remaining + $subOut, 2)];
        }

        // ---------------------------------------------------------------- payroll
        $payroll = (float) Employee::where('facility_id', $facilityId)->where('status', '!=', 'terminated')->get()->sum(fn ($e) => $e->monthly_total);
        foreach ($keys as $k) {
            $put('out_payroll', $k . '-01', -$payroll);
        }

        // ---------------------------------------------------------------- table
        $labels = self::lineLabels();
        $table = [];
        foreach (array_keys($labels) as $line) {
            $table[$line] = collect($keys)->mapWithKeys(fn ($k) => [$k => round($lines[$line][$k] ?? 0, 2)])->all();
        }
        $balance = $opening;
        $summary = [];
        foreach ($keys as $k) {
            $in = collect($table)->filter(fn ($v, $l) => str_starts_with($l, 'in_'))->sum(fn ($v) => $v[$k]);
            $out = collect($table)->filter(fn ($v, $l) => str_starts_with($l, 'out_'))->sum(fn ($v) => $v[$k]);
            $openingK = $balance;
            $balance += $in + $out;
            $summary[$k] = ['opening' => round($openingK, 2), 'in' => round($in, 2), 'out' => round($out, 2), 'net' => round($in + $out, 2), 'closing' => round($balance, 2)];
        }

        return [
            'months' => $keys,
            'opening' => round($opening, 2),
            'table' => $table,
            'labels' => $labels,
            'summary' => $summary,
            'projects' => $projectRows,
            'payroll' => round($payroll, 2),
            'first_negative' => collect($summary)->search(fn ($s) => $s['closing'] < 0) ?: null,
            'lowest' => collect($summary)->min('closing'),
        ];
    }

    public static function lineLabels(): array
    {
        return [
            'in_receivables' => __('تحصيل فواتير قائمة'),
            'in_projects' => __('مستخلصات قادمة من المشاريع'),
            'in_retention' => __('استرداد المحتجزات'),
            'out_payables' => __('سداد فواتير موردين ومقاولي باطن'),
            'out_purchase_orders' => __('أوامر شراء لم تفوتر'),
            'out_subcontracts' => __('المتبقي من عقود الباطن'),
            'out_project_costs' => __('باقي تكاليف المشاريع (مواد ومعدات)'),
            'out_payroll' => __('الرواتب الشهرية'),
        ];
    }

    /** Project end: last schedule phase, else the latest contract end date, else six months from now. */
    public function projectEnd(Product $project): Carbon
    {
        $end = ProjectPhase::where('product_id', $project->id)->max('end_date')
            ?? Contract::where('product_id', $project->id)->whereNotIn('status', ['draft', 'cancelled', 'terminated'])->max('end_date');
        $end = $end ? Carbon::parse($end) : today()->addMonths(6);

        return $end->lt(today()) ? today()->endOfMonth() : $end;
    }

    /** Spread an amount evenly over the months from this one to $end, shifted by $lag months: ['Y-m' => amount]. */
    private function spread(float $amount, Carbon $end, int $lag): array
    {
        if ($amount <= 0.005) {
            return [];
        }
        $from = today()->startOfMonth();
        $end = $end->copy()->startOfMonth();
        if ($end->lt($from)) {
            $end = $from->copy();
        }
        $n = (int) $from->diffInMonths($end) + 1;
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[$from->copy()->addMonths($i + $lag)->format('Y-m')] = $amount / $n;
        }

        return $out;
    }
}
