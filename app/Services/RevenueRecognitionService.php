<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\RevenueRecognition;
use App\Support\ContractingLedger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Revenue over time by percentage of completion (IFRS 15, input method) — الاعتراف بالإيراد حسب نسبة الإنجاز.
 *
 * Invoices and certificates keep posting revenue as they are issued (what was billed).
 * At a period end this service compares that with what has been earned:
 *   percent complete = cost to date / estimated total cost  (cost method, when the project has a budget)
 *                    = certified work / contract value       (survey method, otherwise)
 *   earned to date   = percent × contract value
 *   position         = earned − billed:  + contract asset "work done not yet billed" (1320)
 *                                         − contract liability "billings in excess of work done" (2140)
 * and posts the difference against contract revenue. When the forecast cost exceeds the
 * contract value the whole expected loss is provided for at once (5700 / 2150).
 * Each run reverses the previous run's position, so the ledger always holds the latest one.
 */
class RevenueRecognitionService
{
    public function __construct(private ProjectCostService $costs)
    {
    }

    public const ASSET = ['1320', 'أعمال منفذة لم تفوتر (أصول العقود)', 'Contract assets — unbilled work', 'asset', 'current_asset', 'debit'];
    public const LIABILITY = ['2140', 'فواتير تتجاوز الأعمال المنفذة (التزامات العقود)', 'Contract liabilities — billings in excess', 'liability', 'current_liability', 'credit'];
    public const LOSS_EXPENSE = ['5700', 'خسائر متوقعة على العقود', 'Expected contract losses', 'expense', 'cost_of_sales', 'debit'];
    public const LOSS_PROVISION = ['2150', 'مخصص خسائر العقود', 'Provision for contract losses', 'liability', 'current_liability', 'credit'];

    /** Work billed to the client so far, before VAT: approved progress certificates + other project invoices. */
    public function billedToDate(Product $project, ?string $asOf = null): float
    {
        $certs = PaymentCertificate::where('product_id', $project->id)->where('party', 'client')->where('kind', 'progress')
            ->where('status', 'approved')->when($asOf, fn ($q) => $q->whereDate('approved_at', '<=', $asOf))->with('invoice')->get()
            // a certificate whose invoice was cancelled by a credit note is no longer billed
            ->reject(fn ($c) => $c->invoice && $c->invoice->status === 'cancelled');
        $certInvoiceIds = PaymentCertificate::where('product_id', $project->id)->whereNotNull('invoice_id')->pluck('invoice_id');
        $contractIds = Contract::where('product_id', $project->id)->where('facility_id', $project->facility_id)->pluck('id');
        $other = $contractIds->isEmpty() ? 0.0 : (float) Invoice::whereIn('contract_id', $contractIds)
            ->whereNotIn('id', $certInvoiceIds)
            // advances are a liability until recovered; retention releases were earned with their certificate
            ->whereNotIn('invoice_type', ['down_payment', 'purchase', 'retention'])
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->when($asOf, fn ($q) => $q->whereDate('created_at', '<=', $asOf))
            ->get()->sum(fn ($i) => (float) $i->amount);

        return round((float) $certs->sum('gross_this') + $other, 2);
    }

    /** Work out the position of a project at a date (nothing is saved). */
    public function compute(Product $project, ?string $asOf = null, ?string $method = null): array
    {
        $asOf ??= today()->toDateString();
        $report = $this->costs->report($project);
        $t = $report['totals'];
        $contractValue = $t['contract_value'];
        $costToDate = $this->costs->actualByType($project, $asOf)['total'];
        $billed = $this->billedToDate($project, $asOf);

        // Cost method needs a budget; the survey (output) method can be chosen when costs are not fully recorded
        $method = $method === 'survey' || $t['bac'] <= 0 ? 'survey' : 'cost';
        $estimated = $t['bac'] > 0 ? max((float) $t['eac'], $costToDate) : 0.0;
        if ($method === 'cost') {
            $percent = $estimated > 0 ? min(1, $costToDate / $estimated) : 0;
        } else {
            $certified = (float) PaymentCertificate::where('product_id', $project->id)->where('party', 'client')->where('kind', 'progress')
                ->where('status', 'approved')->whereDate('approved_at', '<=', $asOf)->sum('gross_this');
            $percent = $contractValue > 0 ? min(1, $certified / $contractValue) : 0;
        }
        $earned = round($percent * $contractValue, 2);
        // Expected loss on the whole contract, less the part already in the books through earned revenue − cost
        $expectedLoss = $estimated > 0 ? max(0, $estimated - $contractValue) : 0;
        $provision = $expectedLoss > 0 ? round(max(0, $expectedLoss - max(0, $costToDate - $earned)), 2) : 0.0;

        return [
            'as_of_date' => $asOf,
            'method' => $method,
            'contract_value' => $contractValue,
            'estimated_cost' => round($estimated, 2),
            'cost_to_date' => $costToDate,
            'percent' => round($percent * 100, 3),
            'earned_to_date' => $earned,
            'billed_to_date' => $billed,
            'position' => round($earned - $billed, 2),
            'loss_provision' => $provision,
            'expected_margin' => $estimated > 0 ? round($contractValue - $estimated, 2) : null,
        ];
    }

    public function latest(Product $project): ?RevenueRecognition
    {
        return RevenueRecognition::where('product_id', $project->id)->where('status', 'posted')->latest('id')->first();
    }

    /** Post the position at a date: reverse the previous run, then book the new position and loss provision. */
    public function post(Product $project, ?string $asOf = null, ?string $method = null): RevenueRecognition
    {
        $asOf ??= today()->toDateString();
        abort_if($asOf > today()->toDateString(), 422, __('تاريخ الاعتراف ما يكون في المستقبل'));
        $previous = $this->latest($project);
        abort_if($previous && $previous->as_of_date->toDateString() > $asOf, 422, __('يوجد اعتراف بتاريخ أحدث لهذا المشروع'));
        abort_if($this->costs->contractValue($project) <= 0, 422, __('المشروع ما له قيمة عقد'));

        return \App\Services\JournalService::batch(function () use ($project, $asOf, $previous, $method) {
            $data = $this->compute($project, $asOf, $method);
            $facilityId = (int) $project->facility_id;
            foreach ([self::ASSET, self::LIABILITY, self::LOSS_EXPENSE, self::LOSS_PROVISION] as $a) {
                ChartOfAccount::ensure($facilityId, ...$a);
            }
            $revenue = ContractingLedger::code($facilityId, 'revenue');

            $run = RevenueRecognition::create($data + ['facility_id' => $facilityId, 'product_id' => $project->id, 'status' => 'posted', 'created_by' => Auth::id()]);

            if ($previous) {
                $this->book($run, (float) $previous->position, (float) $previous->loss_provision, $revenue, __('عكس اعتراف') . ' ' . $previous->as_of_date->toDateString(), true);
                $previous->update(['status' => 'superseded']);
            }
            $this->book($run, (float) $run->position, (float) $run->loss_provision, $revenue, __('اعتراف بالإيراد حسب نسبة الإنجاز') . ' ' . number_format((float) $run->percent, 1) . '%');

            return $run;
        });
    }

    /** position > 0: Dr contract asset / Cr revenue; < 0: Dr revenue / Cr contract liability. $undo posts the same lines with the sides swapped. */
    private function book(RevenueRecognition $run, float $position, float $provision, string $revenue, string $label, bool $undo = false): void
    {
        $label .= ' — ' . ($run->project?->title ?: '#' . $run->product_id);
        if (abs($position) >= 0.01) {
            // + earned more than billed (asset); − billed more than earned (liability)
            $amount = abs($position);
            [$dr, $cr] = $position > 0 ? [self::ASSET[0], $revenue] : [$revenue, self::LIABILITY[0]];
            if ($undo) {
                [$dr, $cr] = [$cr, $dr];
            }
            $this->line($run, $dr, 'debit', $amount, $label);
            $this->line($run, $cr, 'credit', $amount, $label);
        }
        if (abs($provision) >= 0.01) {
            [$dr, $cr] = $undo ? [self::LOSS_PROVISION[0], self::LOSS_EXPENSE[0]] : [self::LOSS_EXPENSE[0], self::LOSS_PROVISION[0]];
            $this->line($run, $dr, 'debit', abs($provision), __('مخصص خسارة متوقعة') . ' — ' . $label);
            $this->line($run, $cr, 'credit', abs($provision), __('مخصص خسارة متوقعة') . ' — ' . $label);
        }
    }

    private function line(RevenueRecognition $run, string $code, string $side, float $amount, string $label): void
    {
        $account = ChartOfAccount::forCodeOrFail((int) ($run->facility_id), $code);
        AccountingEntry::create([
            'entry_type' => $side,
            'account_id' => $account->id,
            'account_type' => $account->account_type,
            'amount' => round($amount, 2),
            'description' => $label,
            'reference_type' => 'revenue_recognition',
            'reference_id' => $run->id,
            'facility_id' => $run->facility_id,
            'entry_date' => $run->as_of_date,
        ]);
    }
}
