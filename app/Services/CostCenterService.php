<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\PurchaseOrder;
use App\Models\RevenueRecognition;
use App\Support\ContractingLedger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cost centres and branches (مراكز التكلفة والفروع).
 * Every project is a cost centre of its own (created on first use); the company adds
 * departments such as head office or the equipment yard. Automatic postings find their
 * project from the contract, invoice, certificate or purchase order they come from.
 */
class CostCenterService
{
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** The project's own cost centre (created on first use). */
    public static function forProject(Product $project): CostCenter
    {
        $existing = CostCenter::where('facility_id', $project->facility_id)->where('product_id', $project->id)->where('type', 'project')->first();
        if ($existing) {
            return $existing;
        }
        $center = CostCenter::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'type' => 'project',
            'code' => 'P-' . $project->id,
            'is_active' => true,
        ]);
        $center->translations()->create(['locale' => app()->getLocale(), 'name' => $project->title ?: (__('مشروع') . ' #' . $project->id)]);

        return $center;
    }

    /** Cost centre of an entry that has none: through the project it can be traced to. */
    public static function resolve(AccountingEntry $entry): ?int
    {
        if (!$entry->facility_id || !ContractingLedger::isContractor((int) $entry->facility_id)) {
            return null;
        }
        if ($entry->reference_type === 'reversal' && $entry->reference_id) {
            return AccountingEntry::whereKey($entry->reference_id)->value('cost_center_id');
        }
        $projectId = self::projectOf($entry->reference_type, $entry->reference_id, $entry->contract_id, (int) $entry->facility_id);
        if (!$projectId) {
            return null;
        }

        return self::$cache['center'][$projectId] ??= (function () use ($projectId) {
            $project = Product::find($projectId);

            return $project ? self::forProject($project)->id : null;
        })();
    }

    /** Top-level project id behind a posting (null = company overhead). */
    public static function projectOf(?string $type, $id, $contractId, int $facilityId): ?int
    {
        $key = $type . ':' . $id . ':' . $contractId;
        if (array_key_exists($key, self::$cache['project'] ?? [])) {
            return self::$cache['project'][$key];
        }
        $productId = null;
        if ($contractId) {
            $productId = Contract::whereKey($contractId)->value('product_id');
        }
        if (!$productId && $id) {
            $productId = match ($type) {
                'payment_certificate' => PaymentCertificate::whereKey($id)->value('product_id'),
                'project_cost_entry' => ProjectCostEntry::whereKey($id)->value('product_id'),
                'revenue_recognition' => RevenueRecognition::whereKey($id)->value('product_id'),
                'purchase_order' => PurchaseOrder::whereKey($id)->value('product_id'),
                'delay_penalty' => \App\Models\DelayTerm::whereKey(\App\Models\DelayPenalty::whereKey($id)->value('delay_term_id'))->value('product_id'),
                'subcontract_guarantee' => \App\Models\Subcontract::whereKey(\App\Models\SubcontractGuarantee::whereKey($id)->value('subcontract_id'))->value('product_id'),
                'petty_cash_transaction' => \App\Models\PettyCashTransaction::whereKey($id)->value('product_id'),
                'invoice', 'invoice_cancel' => self::projectOfInvoice((int) $id, $facilityId),
                'payment', 'payment_reversal' => self::projectOfPayment((int) $id, $facilityId),
                default => null,
            };
        }
        if ($productId) {
            // A contract on a unit of the project belongs to the project: climb the tree to its top
            for ($depth = 0; $depth < 20 && ($parent = Product::whereKey($productId)->value('parent_id')); $depth++) {
                $productId = $parent;
            }
        }

        return self::$cache['project'][$key] = $productId ? (int) $productId : null;
    }

    private static function projectOfInvoice(int $invoiceId, int $facilityId): ?int
    {
        $invoice = Invoice::withTrashed()->where('facility_id', $facilityId)->find($invoiceId);
        if (!$invoice) {
            return null;
        }
        if ($invoice->contract_id) {
            return Contract::whereKey($invoice->contract_id)->value('product_id');
        }
        $fromCert = PaymentCertificate::where('invoice_id', $invoice->id)->value('product_id');
        if ($fromCert) {
            return $fromCert;
        }
        if (str_starts_with((string) $invoice->invoice_number, 'VINV-')) {
            return PurchaseOrder::where('facility_id', $facilityId)->where('reference', substr($invoice->invoice_number, 5))->value('product_id');
        }

        return null;
    }

    private static function projectOfPayment(int $id, int $facilityId): ?int
    {
        // Customer payments reference the payment; supplier payments reference the vendor invoice
        $payment = Payment::where('facility_id', $facilityId)->find($id);
        if ($payment) {
            if ($payment->contract_id) {
                return Contract::whereKey($payment->contract_id)->value('product_id');
            }
            if ($payment->invoice_id) {
                return self::projectOfInvoice((int) $payment->invoice_id, $facilityId);
            }
        }

        return self::projectOfInvoice($id, $facilityId);
    }

    // ================================================================= report

    /**
     * Profit and loss by cost centre for a date range: revenue, direct cost and other
     * expenses of each centre; entries that can't be traced fall under "company overheads".
     * Entries saved before cost centres existed are traced on the fly.
     */
    public function profitAndLoss(int $facilityId, string $from, string $to, ?int $branchId = null): array
    {
        $accounts = ChartOfAccount::where('facility_id', $facilityId)->get()->keyBy('id');
        $groups = AccountingEntry::where('facility_id', $facilityId)
            ->whereBetween('entry_date', [$from, $to])
            ->whereIn('account_type', ['revenue', 'expense', 'cost_of_sales'])
            ->excludingClosing()
            ->selectRaw("cost_center_id, reference_type, reference_id, contract_id, account_id,
                SUM(CASE WHEN entry_type='credit' THEN amount ELSE -amount END) AS net")
            ->groupBy('cost_center_id', 'reference_type', 'reference_id', 'contract_id', 'account_id')
            ->get();

        $centers = CostCenter::where('facility_id', $facilityId)->with(['translations', 'branch.translations', 'project.translations'])->get()->keyBy('id');
        $rows = [];
        foreach ($groups as $g) {
            $centerId = $g->cost_center_id;
            if (!$centerId) {
                if ($g->reference_type === 'reversal') {
                    $centerId = AccountingEntry::whereKey($g->reference_id)->value('cost_center_id');
                }
                $projectId = $centerId ? null : self::projectOf($g->reference_type, $g->reference_id, $g->contract_id, $facilityId);
                if ($projectId && ($project = Product::find($projectId))) {
                    $centerId = self::forProject($project)->id;
                    if (!$centers->has($centerId)) {
                        $centers->put($centerId, CostCenter::with(['translations', 'branch.translations', 'project.translations'])->find($centerId));
                    }
                }
            }
            $account = $accounts->get($g->account_id);
            if (!$account) {
                continue;
            }
            $key = $centerId ?: 0;
            $rows[$key] ??= ['center' => $centerId ? $centers->get($centerId) : null, 'revenue' => 0.0, 'direct_cost' => 0.0, 'expenses' => 0.0];
            $net = (float) $g->net;
            if ($account->account_type === 'revenue') {
                $rows[$key]['revenue'] += $net;
            } elseif ($account->account_category === 'cost_of_sales' || $account->account_type === 'cost_of_sales') {
                $rows[$key]['direct_cost'] -= $net;
            } else {
                $rows[$key]['expenses'] -= $net;
            }
        }

        $rows = collect($rows)->map(function ($r) {
            $r['revenue'] = round($r['revenue'], 2);
            $r['direct_cost'] = round($r['direct_cost'], 2);
            $r['expenses'] = round($r['expenses'], 2);
            $r['gross'] = round($r['revenue'] - $r['direct_cost'], 2);
            $r['net'] = round($r['gross'] - $r['expenses'], 2);
            $r['branch_id'] = $r['center']?->branch_id;

            return $r;
        });
        if ($branchId) {
            $rows = $rows->filter(fn ($r) => (int) $r['branch_id'] === $branchId);
        }
        $rows = $rows->sortBy(fn ($r) => $r['center'] ? $r['center']->code : 'zzz')->values();

        $byBranch = $rows->groupBy(fn ($r) => $r['branch_id'] ?: 0)->map(fn (Collection $g) => [
            'revenue' => round($g->sum('revenue'), 2),
            'direct_cost' => round($g->sum('direct_cost'), 2),
            'expenses' => round($g->sum('expenses'), 2),
            'net' => round($g->sum('net'), 2),
        ]);

        return [
            'rows' => $rows,
            'by_branch' => $byBranch,
            'totals' => [
                'revenue' => round($rows->sum('revenue'), 2),
                'direct_cost' => round($rows->sum('direct_cost'), 2),
                'expenses' => round($rows->sum('expenses'), 2),
                'net' => round($rows->sum('net'), 2),
            ],
        ];
    }

    /** Give every project of the company its cost centre (projects created before cost centres existed). */
    public function ensureProjectCenters(int $facilityId): void
    {
        Product::where('facility_id', $facilityId)->projects()
            ->whereNotIn('id', CostCenter::where('facility_id', $facilityId)->whereNotNull('product_id')->select('product_id'))
            ->with('translations')->get()->each(fn ($p) => self::forProject($p));
    }

    public function nextBranchCode(int $facilityId): string
    {
        return 'B' . str_pad((string) (Branch::where('facility_id', $facilityId)->count() + 1), 2, '0', STR_PAD_LEFT);
    }

    public function nextCenterCode(int $facilityId): string
    {
        $n = CostCenter::where('facility_id', $facilityId)->where('type', 'department')->count() + 1;
        do {
            $code = 'D-' . str_pad((string) $n++, 2, '0', STR_PAD_LEFT);
        } while (CostCenter::where('facility_id', $facilityId)->where('code', $code)->exists());

        return $code;
    }
}
