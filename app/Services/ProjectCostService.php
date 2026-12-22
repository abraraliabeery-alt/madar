<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\BoqItemBudget;
use App\Models\Contract;
use App\Models\EmployeeAttendance;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\PurchaseOrder;
use App\Models\Subcontract;
use App\Support\ContractingLedger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Cost control of a contracting project (التحكم بالتكاليف):
 * the estimated cost of each BOQ line, what it has actually cost so far,
 * the value of the work done at budget rates (earned value), and the
 * forecast cost at completion — per line and for the whole project.
 *
 * Actual cost sources: purchase orders (materials, before VAT), site attendance
 * (labour), approved subcontractor certificates (gross) and direct cost entries.
 * A purchase order line or subcontract tagged with a BOQ line, and allocation
 * entries, tell which line a cost belongs to; the rest is shown as unallocated.
 */
class ProjectCostService
{
    public const TYPES = ['materials', 'labour', 'equipment', 'subcontract', 'other'];

    /** Ledger purpose each cost family posts to (see ContractingLedger). */
    public const LEDGER = ['materials' => 'materials', 'labour' => 'labour', 'equipment' => 'equipment', 'subcontract' => 'subcontract', 'other' => 'other_direct'];

    public function __construct(private ContractingService $contracting)
    {
    }

    // ================================================================= contract value

    /** Signed contract value (or the original BOQ when no contract yet) + approved variation orders. */
    public function contractValue(Product $project): float
    {
        $boq = $this->contracting->boqSummary($project);
        $signed = (float) Contract::where('product_id', $project->id)->where('facility_id', $project->facility_id)
            ->whereNotIn('status', ['draft', 'cancelled', 'terminated'])->sum('total_amount');

        return round(($signed ?: $boq['original']) + $boq['approved_variations'], 2);
    }

    // ================================================================= actual cost

    /** Actual cost to date of the whole project, by cost family. */
    public function actualByType(Product $project, ?string $upTo = null): array
    {
        $direct = ProjectCostEntry::where('product_id', $project->id)->where('kind', 'direct')
            ->when($upTo, fn ($q) => $q->whereDate('entry_date', '<=', $upTo))
            ->selectRaw('cost_type, SUM(amount) total')->groupBy('cost_type')->pluck('total', 'cost_type');

        $materials = (float) PurchaseOrder::where('product_id', $project->id)->whereNotIn('status', ['draft', 'cancelled'])
            ->when($upTo, fn ($q) => $q->whereDate('created_at', '<=', $upTo))->sum('subtotal');
        $labour = (float) EmployeeAttendance::where('product_id', $project->id)->where('status', 'present')
            ->when($upTo, fn ($q) => $q->whereDate('date', '<=', $upTo))
            ->with('employee')->get()->sum(fn ($a) => $a->employee?->daily_cost ?? 0);
        $subcontract = (float) PaymentCertificate::where('product_id', $project->id)->where('party', 'subcontractor')
            ->where('kind', 'progress')->where('status', 'approved')
            ->when($upTo, fn ($q) => $q->whereDate('approved_at', '<=', $upTo))->sum('gross_this');

        $out = [
            'materials' => $materials + (float) ($direct['materials'] ?? 0),
            'labour' => $labour + (float) ($direct['labour'] ?? 0),
            'equipment' => (float) ($direct['equipment'] ?? 0),
            'subcontract' => $subcontract + (float) ($direct['subcontract'] ?? 0),
            'other' => (float) ($direct['other'] ?? 0),
        ];
        $out = array_map(fn ($v) => round($v, 2), $out);
        $out['total'] = round(array_sum($out), 2);

        return $out;
    }

    /** Actual cost assigned to each BOQ line: [boq_item_id => [type => amount]]. */
    public function actualByItem(Product $project): array
    {
        $rows = [];
        $add = function ($itemId, $type, $amount) use (&$rows) {
            if ($itemId) {
                $rows[$itemId][$type] = round(($rows[$itemId][$type] ?? 0) + (float) $amount, 2);
            }
        };

        // Purchase order lines tagged with a BOQ line (before VAT)
        DB::table('purchase_order_items')->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->where('purchase_orders.product_id', $project->id)->whereNotIn('purchase_orders.status', ['draft', 'cancelled'])
            ->whereNotNull('purchase_order_items.boq_item_id')
            ->selectRaw('purchase_order_items.boq_item_id, SUM(purchase_order_items.total) total')
            ->groupBy('purchase_order_items.boq_item_id')->get()
            ->each(fn ($r) => $add($r->boq_item_id, 'materials', $r->total));

        // Subcontracts tagged with a BOQ line: their approved certificates
        Subcontract::where('product_id', $project->id)->whereNotNull('boq_item_id')->get()->each(function ($sub) use ($add) {
            $add($sub->boq_item_id, 'subcontract', PaymentCertificate::where('subcontract_id', $sub->id)
                ->where('kind', 'progress')->where('status', 'approved')->sum('gross_this'));
        });

        // Direct costs and allocations on a BOQ line
        ProjectCostEntry::where('product_id', $project->id)->whereNotNull('boq_item_id')
            ->selectRaw('boq_item_id, cost_type, SUM(amount) total')->groupBy('boq_item_id', 'cost_type')->get()
            ->each(fn ($r) => $add($r->boq_item_id, $r->cost_type, $r->total));

        return $rows;
    }

    // ================================================================= the cost report

    /**
     * Budget vs actual per BOQ line and for the project.
     * progress = measured quantity / BOQ quantity; earned = budget × progress;
     * forecast at completion (EAC) = actual + (budget − earned): the remaining work at budget rates.
     */
    public function report(Product $project): array
    {
        $items = BoqItem::where('product_id', $project->id)->effective()->with('translations')->orderBy('sort')->orderBy('id')->get();
        $budgets = BoqItemBudget::whereIn('boq_item_id', $items->pluck('id'))->get()->keyBy('boq_item_id');
        $actual = $this->actualByItem($project);

        $rows = $items->map(function (BoqItem $item) use ($budgets, $actual) {
            $budget = $budgets->get($item->id);
            $bud = collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => (float) ($budget?->{$t} ?? 0)])->all();
            $bac = round(array_sum($bud), 2);
            $act = collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => (float) ($actual[$item->id][$t] ?? 0)])->all();
            $ac = round(array_sum($act), 2);
            $qty = (float) $item->quantity;
            $measured = $this->contracting->certifiedQty($item);
            $progress = $qty > 0 ? min(1, $measured / $qty) : 0.0;
            $ev = round($bac * $progress, 2);
            $eac = round($ac + max(0, $bac - $ev), 2);

            return [
                'item' => $item,
                'value' => $item->total,
                'budget' => $bud,
                'bac' => $bac,
                'actual' => $act,
                'ac' => $ac,
                'measured' => $measured,
                'progress' => round($progress * 100, 1),
                'ev' => $ev,
                'variance' => round($ev - $ac, 2),               // + under budget, − over budget
                'eac' => $eac,
                'margin' => round($item->total - $eac, 2),
                'over' => $bac > 0 && $ac > $ev + 0.01,
                'unit_cost' => $qty > 0 ? round($bac / $qty, 2) : 0,
            ];
        });

        $projectActual = $this->actualByType($project);
        $allocated = collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => round($rows->sum(fn ($r) => $r['actual'][$t]), 2)])->all();
        $unallocated = collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => round($projectActual[$t] - $allocated[$t], 2)])->all();

        $bac = round($rows->sum('bac'), 2);
        $ev = round($rows->sum('ev'), 2);
        $ac = $projectActual['total'];
        $value = $this->contractValue($project);
        // Whole project: actual (allocated or not) + the work left at budget rates
        $eac = $bac > 0 ? round($ac + max(0, $bac - $ev), 2) : null;

        return [
            'rows' => $rows,
            'totals' => [
                'value' => round($rows->sum('value'), 2),
                'contract_value' => $value,
                'bac' => $bac,
                'budget' => collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => round($rows->sum(fn ($r) => $r['budget'][$t]), 2)])->all(),
                'ev' => $ev,
                'ac' => $ac,
                'actual' => $projectActual,
                'allocated' => $allocated,
                'unallocated' => $unallocated,
                'unallocated_total' => round(array_sum($unallocated), 2),
                'variance' => round($ev - $ac, 2),
                'eac' => $eac,
                'margin' => $eac !== null ? round($value - $eac, 2) : null,
                'budget_margin' => $bac > 0 ? round($value - $bac, 2) : null,
                'progress' => $bac > 0 ? round($ev / $bac * 100, 1) : null,
                'cpi' => $ac > 0 && $ev > 0 ? round($ev / $ac, 2) : null,   // > 1 = cheaper than budget
                'items_without_budget' => $rows->where('bac', 0)->count(),
                'items_over' => $rows->where('over', true)->count(),
            ],
        ];
    }

    // ================================================================= editing

    /** Save the budget of several BOQ lines: [boq_item_id => [type => amount]]. */
    public function saveBudgets(Product $project, array $lines): int
    {
        $ids = BoqItem::where('product_id', $project->id)->whereIn('id', array_keys($lines))->pluck('id');
        $n = 0;
        foreach ($ids as $id) {
            $values = collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => round(max(0, (float) ($lines[$id][$t] ?? 0)), 2)])->all();
            $existing = BoqItemBudget::where('boq_item_id', $id)->first();
            if (!$existing && array_sum($values) == 0) {
                continue;
            }
            BoqItemBudget::updateOrCreate(['boq_item_id' => $id], $values + ['facility_id' => $project->facility_id, 'product_id' => $project->id]);
            $n++;
        }

        return $n;
    }

    /** Budget from a rate: the BOQ line's quantity × unit cost per family (e.g. materials 120/m3). */
    public function budgetFromUnitCosts(BoqItem $item, array $unitCosts): array
    {
        return collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => round((float) $item->quantity * max(0, (float) ($unitCosts[$t] ?? 0)), 2)])->all();
    }

    /**
     * Record a project cost. A direct cost paid from cash/bank or owed to a supplier posts
     * Dr cost / Cr the chosen account; an allocation only assigns an already counted cost to a BOQ line.
     */
    public function record(Product $project, array $data): ProjectCostEntry
    {
        return \App\Services\JournalService::batch(function () use ($project, $data) {
            $kind = $data['kind'] ?? 'direct';
            abort_if($kind === 'allocation' && empty($data['boq_item_id']), 422, __('التوزيع يحتاج بند من جدول الكميات'));
            if ($kind === 'allocation') {
                $report = $this->report($project);
                $free = (float) ($report['totals']['unallocated'][$data['cost_type']] ?? 0);
                abort_if((float) $data['amount'] > $free + 0.01, 422, __('المبلغ أكبر من التكلفة غير الموزعة من هذا النوع') . ' (' . number_format($free, 2) . ')');
            }
            $entry = ProjectCostEntry::create([
                'facility_id' => $project->facility_id,
                'product_id' => $project->id,
                'boq_item_id' => $data['boq_item_id'] ?? null,
                'cost_type' => $data['cost_type'],
                'kind' => $kind,
                'entry_date' => $data['entry_date'] ?? today()->toDateString(),
                'quantity' => $data['quantity'] ?? null,
                'amount' => round((float) $data['amount'], 2),
                'paid_from' => $kind === 'direct' ? ($data['paid_from'] ?? null) : null,
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $entry->translations()->create(['locale' => app()->getLocale(), 'description' => $data['description'] ?? ProjectCostEntry::typeLabels()[$entry->cost_type]]);

            if ($entry->kind === 'direct' && $entry->paid_from) {
                $label = __('تكلفة مشروع') . ' — ' . $entry->tr('description');
                $this->post($entry, ContractingLedger::code($project->facility_id, self::LEDGER[$entry->cost_type]), 'debit', $label);
                $this->post($entry, $entry->paid_from, 'credit', $label);
            }

            return $entry;
        });
    }

    /** Remove a cost entry; its postings are reversed (a closed period refuses it). */
    public function remove(ProjectCostEntry $entry): void
    {
        \App\Services\JournalService::batch(function () use ($entry) {
            AccountingEntry::where('facility_id', $entry->facility_id)->where('reference_type', 'project_cost_entry')
                ->where('reference_id', $entry->id)->where('is_reversed', false)->get()
                ->each(fn ($e) => $e->reverse(Auth::id(), __('حذف تكلفة مشروع')));
            $entry->delete();
        }, ['join' => true]);
    }

    private function post(ProjectCostEntry $entry, string $code, string $side, string $label): void
    {
        $account = \App\Models\ChartOfAccount::forCodeOrFail((int) ($entry->facility_id), $code);
        AccountingEntry::create([
            'entry_type' => $side,
            'account_id' => $account->id,
            'account_type' => $account->account_type,
            'amount' => $entry->amount,
            'description' => $label,
            'reference_type' => 'project_cost_entry',
            'reference_id' => $entry->id,
            'facility_id' => $entry->facility_id,
            'entry_date' => $entry->entry_date,
        ]);
    }
}
