<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\DailyReport;
use App\Models\Equipment;
use App\Models\EquipmentLog;
use App\Models\EquipmentMaintenance;
use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\InventoryMovement;
use App\Models\Ncr;
use App\Models\PettyCashFund;
use App\Models\PettyCashTransaction;
use App\Models\Product;
use App\Models\ProjectCostEntry;
use App\Models\SafetyIncident;
use App\Models\StockCount;
use App\Support\ContractingLedger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Site operations and their cost (شغل الموقع):
 *  - daily site report: hired labour by trade and equipment hours become project cost when approved;
 *  - equipment: hours × hourly rate charged to the project (Dr 5500 project / Cr 5510 absorbed),
 *    maintenance posted as company equipment expense (5520);
 *  - petty cash: top-up Dr 1160, approved expense Dr cost (+1140 VAT) / Cr 1160, return Cr 1160;
 *  - quality and safety: incidents, checklists, non-conformance reports, safety KPIs;
 *  - warehouses: stock per store, transfers and physical counts (quantities only — materials
 *    are costed to the project when bought, so counts adjust quantities, not the ledger).
 */
class SiteOperationsService
{
    public const PETTY_CASH = '1160';
    public const LABOUR_ACCRUED = '2170';
    public const EQUIPMENT_ABSORBED = '5510';
    public const EQUIPMENT_MAINTENANCE = '5520';

    public function __construct(private ProjectCostService $costs)
    {
    }

    // ================================================================= ledger helpers

    public static function ensureAccounts(int $facilityId): void
    {
        ChartOfAccount::ensure($facilityId, self::PETTY_CASH, 'العهد النقدية', 'Petty cash funds', 'asset', 'current_asset', 'debit');
        ChartOfAccount::ensure($facilityId, self::LABOUR_ACCRUED, 'أجور عمالة يومية مستحقة', 'Accrued daily labour wages', 'liability', 'current_liability', 'credit');
        ChartOfAccount::ensure($facilityId, self::EQUIPMENT_ABSORBED, 'تكاليف معدات محملة على المشاريع', 'Equipment costs absorbed by projects', 'expense', 'cost_of_sales', 'credit');
        ChartOfAccount::ensure($facilityId, self::EQUIPMENT_MAINTENANCE, 'صيانة وتشغيل المعدات', 'Equipment maintenance & running', 'expense', 'cost_of_sales', 'debit');
    }

    private function post(int $facilityId, string $code, string $side, float $amount, string $label, string $refType, int $refId, $date): void
    {
        if (round($amount, 2) <= 0) {
            return;
        }
        $account = ChartOfAccount::forCodeOrFail((int) ($facilityId), $code);
        AccountingEntry::create([
            'entry_type' => $side,
            'account_id' => $account->id,
            'account_type' => $account->account_type,
            'amount' => round($amount, 2),
            'description' => $label,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'facility_id' => $facilityId,
            'entry_date' => $date,
        ]);
    }

    private function reverse(int $facilityId, string $refType, int $refId, string $why): void
    {
        AccountingEntry::where('facility_id', $facilityId)->where('reference_type', $refType)->where('reference_id', $refId)
            ->where('is_reversed', false)->get()->each(fn ($e) => $e->reverse(Auth::id(), $why));
    }

    // ================================================================= daily report

    /** Submit a draft report for approval. */
    /**
     * Start a new daily report from the company's last report before it: weather, working hours, the labour crews
     * (trade, subcontractor, BOQ line, workers, hours, daily rate) and the BOQ lines worked on. Quantities are not
     * copied — what was executed today is measured today. Returns false when there is nothing to copy from.
     */
    public function copyFromPrevious(DailyReport $report): bool
    {
        $prev = DailyReport::where('product_id', $report->product_id)->where('submitted_by_facility_id', (int) $report->submitted_by_facility_id)
            ->whereDate('report_date', '<', $report->report_date)->with(['labour', 'progress'])->orderByDesc('report_date')->first();
        if (!$prev) {
            return false;
        }
        $report->update(['weather' => $prev->weather, 'work_hours' => $prev->work_hours]);
        foreach ($prev->labour as $l) {
            $report->labour()->create($l->only(['trade', 'subcontract_id', 'boq_item_id', 'workers', 'hours', 'daily_rate', 'cost']));
        }
        foreach ($prev->progress->unique('boq_item_id') as $p) {
            $report->progress()->create(['boq_item_id' => $p->boq_item_id, 'quantity' => 0]);
        }

        return true;
    }

    public function submitReport(DailyReport $report): void
    {
        abort_unless($report->status === 'draft', 422, __('التقرير ليس مسودة'));
        $report->update(['status' => 'submitted', 'submitted_by' => Auth::id()]);
    }

    /**
     * Approve a daily report: hired labour lines become labour cost of the project
     * (Dr 5300 / Cr 2170 accrued wages) and its equipment hours are charged at their rate.
     */
    public function approveReport(DailyReport $report): void
    {
        abort_if($report->status === 'approved', 422, __('التقرير معتمد من قبل'));
        \App\Services\JournalService::batch(function () use ($report) {
            self::ensureAccounts($report->facility_id);
            $project = Product::findOrFail($report->product_id);
            $date = $report->report_date->toDateString();
            foreach ($report->labour()->whereNull('subcontract_id')->whereNull('project_cost_entry_id')->get() as $line) {
                if ((float) $line->cost <= 0) {
                    continue;
                }
                $entry = $this->costs->record($project, [
                    'cost_type' => 'labour',
                    'kind' => 'direct',
                    'boq_item_id' => $line->boq_item_id,
                    'entry_date' => $date,
                    'quantity' => $line->workers,
                    'amount' => $line->cost,
                    'paid_from' => self::LABOUR_ACCRUED,
                    'source_type' => 'daily_report_labour',
                    'source_id' => $line->id,
                    'description' => __('عمالة يومية') . ' — ' . __(\App\Support\SiteLabels::trade($line->trade)) . ' × ' . $line->workers . ' (' . $date . ')',
                ]);
                $line->update(['project_cost_entry_id' => $entry->id]);
            }
            foreach ($report->equipmentLogs()->whereNull('project_cost_entry_id')->get() as $log) {
                $this->chargeLog($log);
            }
            $report->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now()]);
        });
    }

    /** Own staff on site that day (from attendance) — headcount only, their cost comes from attendance. */
    public function staffOnSite(DailyReport $report): int
    {
        return DB::table('employee_attendances')->where('facility_id', $report->facility_id)->where('product_id', $report->product_id)
            ->whereDate('date', $report->report_date)->where('status', 'present')->count();
    }

    /** Quantity recorded in daily reports per BOQ line (approved reports). */
    public function reportedProgress(Product $project): array
    {
        return DB::table('daily_report_progress as p')->join('daily_reports as r', 'r.id', '=', 'p.daily_report_id')
            ->where('r.product_id', $project->id)->where('r.status', 'approved')
            ->selectRaw('p.boq_item_id, SUM(p.quantity) q')->groupBy('p.boq_item_id')->pluck('q', 'boq_item_id')
            ->map(fn ($v) => (float) $v)->all();
    }

    // ================================================================= equipment

    /** Log hours of an equipment on a project; charged now unless it belongs to an unapproved daily report. */
    public function logEquipment(Equipment $equipment, array $data, ?DailyReport $report = null): EquipmentLog
    {
        return \App\Services\JournalService::batch(function () use ($equipment, $data, $report) {
            $rate = (float) ($data['rate'] ?? 0) ?: (float) $equipment->hourly_rate;
            $hours = (float) $data['hours'];
            $log = EquipmentLog::create([
                'facility_id' => $equipment->facility_id,
                'equipment_id' => $equipment->id,
                'product_id' => $data['product_id'],
                'boq_item_id' => $data['boq_item_id'] ?? null,
                'daily_report_id' => $report?->id,
                'log_date' => $data['log_date'] ?? ($report?->report_date?->toDateString() ?? today()->toDateString()),
                'hours' => $hours,
                'idle_hours' => $data['idle_hours'] ?? 0,
                'fuel_litres' => $data['fuel_litres'] ?? null,
                'rate' => $rate,
                'cost' => round($hours * $rate, 2),
                'operator_employee_id' => $data['operator_employee_id'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $equipment->update([
                'meter_hours' => (float) $equipment->meter_hours + $hours,
                'current_product_id' => $data['product_id'],
                'status' => $equipment->status === 'available' ? 'in_use' : $equipment->status,
            ]);
            if (!$report || $report->status === 'approved') {
                $this->chargeLog($log);
            }

            return $log;
        });
    }

    /** Charge an equipment log to its project: cost entry + Dr 5500 (project) / Cr 5510 (company). */
    private function chargeLog(EquipmentLog $log): void
    {
        if ((float) $log->cost <= 0) {
            return;
        }
        self::ensureAccounts($log->facility_id);
        $project = Product::findOrFail($log->product_id);
        $equipment = $log->equipment;
        $label = __('تشغيل معدة') . ' — ' . ($equipment->code . ' ' . $equipment->tr('name')) . ' · ' . rtrim(rtrim(number_format((float) $log->hours, 2, '.', ''), '0'), '.') . ' ' . __('ساعة');
        $entry = $this->costs->record($project, [
            'cost_type' => 'equipment',
            'kind' => 'direct',
            'boq_item_id' => $log->boq_item_id,
            'entry_date' => $log->log_date->toDateString(),
            'quantity' => $log->hours,
            'amount' => $log->cost,
            'source_type' => 'equipment_log',
            'source_id' => $log->id,
            'description' => $label,
        ]);
        $this->post($log->facility_id, ContractingLedger::code($log->facility_id, 'equipment'), 'debit', (float) $log->cost, $label, 'project_cost_entry', $entry->id, $log->log_date);
        $this->post($log->facility_id, self::EQUIPMENT_ABSORBED, 'credit', (float) $log->cost, $label, 'equipment_log', $log->id, $log->log_date);
        $log->update(['project_cost_entry_id' => $entry->id]);
    }

    public function removeLog(EquipmentLog $log): void
    {
        abort_if($log->daily_report_id && $log->dailyReport?->status === 'approved', 422, __('السجل من تقرير يومي معتمد'));
        \App\Services\JournalService::batch(function () use ($log) {
            if ($log->project_cost_entry_id && ($entry = ProjectCostEntry::find($log->project_cost_entry_id))) {
                $this->costs->remove($entry);
            }
            $this->reverse($log->facility_id, 'equipment_log', $log->id, __('حذف سجل تشغيل معدة'));
            $equipment = $log->equipment;
            $equipment->update(['meter_hours' => max(0, (float) $equipment->meter_hours - (float) $log->hours)]);
            $log->delete();
        });
    }

    /** Maintenance: Dr 5520 (+ 1140 VAT) / Cr cash, bank or supplier. */
    public function recordMaintenance(Equipment $equipment, array $data): EquipmentMaintenance
    {
        return \App\Services\JournalService::batch(function () use ($equipment, $data) {
            self::ensureAccounts($equipment->facility_id);
            $m = EquipmentMaintenance::create([
                'facility_id' => $equipment->facility_id,
                'equipment_id' => $equipment->id,
                'type' => $data['type'],
                'maintenance_date' => $data['maintenance_date'],
                'meter_hours' => $data['meter_hours'] ?? $equipment->meter_hours,
                'cost' => round((float) ($data['cost'] ?? 0), 2),
                'vat_amount' => round((float) ($data['vat_amount'] ?? 0), 2),
                'paid_from' => ($data['cost'] ?? 0) > 0 ? ($data['paid_from'] ?? null) : null,
                'next_due_date' => $data['next_due_date'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $m->translations()->create(['locale' => app()->getLocale(), 'description' => $data['description'] ?? __('صيانة')]);
            if (!empty($data['meter_hours']) && (float) $data['meter_hours'] > (float) $equipment->meter_hours) {
                $equipment->update(['meter_hours' => $data['meter_hours']]);
            }
            if ($m->paid_from) {
                $label = __('صيانة معدة') . ' — ' . $equipment->code . ' ' . $equipment->tr('name');
                $this->post($m->facility_id, self::EQUIPMENT_MAINTENANCE, 'debit', (float) $m->cost, $label, 'equipment_maintenance', $m->id, $m->maintenance_date);
                $this->post($m->facility_id, '1140', 'debit', (float) $m->vat_amount, $label, 'equipment_maintenance', $m->id, $m->maintenance_date);
                $this->post($m->facility_id, $m->paid_from, 'credit', (float) $m->cost + (float) $m->vat_amount, $label, 'equipment_maintenance', $m->id, $m->maintenance_date);
            }

            return $m;
        });
    }

    /** Hours, cost charged and maintenance of each equipment over a period, and where it worked. */
    public function equipmentReport(int $facilityId, string $from, string $to): array
    {
        $logs = EquipmentLog::where('facility_id', $facilityId)->whereBetween('log_date', [$from, $to])->get();
        $maint = EquipmentMaintenance::where('facility_id', $facilityId)->whereBetween('maintenance_date', [$from, $to])
            ->selectRaw('equipment_id, SUM(cost) c')->groupBy('equipment_id')->pluck('c', 'equipment_id');
        $days = max(1, \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) + 1);
        $rows = [];
        foreach ($logs->groupBy('equipment_id') as $id => $g) {
            $rows[$id] = [
                'hours' => round($g->sum('hours'), 2),
                'idle' => round($g->sum('idle_hours'), 2),
                'charged' => round($g->sum('cost'), 2),
                'pending' => round($g->whereNull('project_cost_entry_id')->sum('cost'), 2),
                'projects' => $g->groupBy('product_id')->map(fn ($x) => ['hours' => round($x->sum('hours'), 2), 'cost' => round($x->sum('cost'), 2)])->all(),
                'utilisation' => round($g->sum('hours') / ($days * 8) * 100, 1),
            ];
        }
        foreach ($maint as $id => $c) {
            $rows[$id] = ($rows[$id] ?? ['hours' => 0, 'idle' => 0, 'charged' => 0, 'pending' => 0, 'projects' => [], 'utilisation' => 0]);
            $rows[$id]['maintenance'] = round((float) $c, 2);
        }

        return $rows;
    }

    // ================================================================= petty cash

    public function fundBalance(PettyCashFund $fund): array
    {
        $tx = $fund->transactions()->get();
        $in = $tx->where('type', 'top_up')->where('status', 'approved')->sum('amount');
        $spent = $tx->where('type', 'expense')->where('status', 'approved')->sum(fn ($t) => (float) $t->amount + (float) $t->vat_amount);
        $returned = $tx->where('type', 'return')->where('status', 'approved')->sum('amount');
        $pending = $tx->where('type', 'expense')->where('status', 'pending')->sum(fn ($t) => (float) $t->amount + (float) $t->vat_amount);
        $balance = round($in - $spent - $returned, 2);

        return ['balance' => $balance, 'pending' => round($pending, 2), 'available' => round($balance - $pending, 2), 'spent' => round($spent, 2)];
    }

    /** Hand cash to the custodian: Dr 1160 / Cr cash or bank. */
    public function topUp(PettyCashFund $fund, array $data): PettyCashTransaction
    {
        return \App\Services\JournalService::batch(function () use ($fund, $data) {
            self::ensureAccounts($fund->facility_id);
            if ($fund->limit_amount > 0) {
                $bal = $this->fundBalance($fund)['balance'];
                abort_if($bal + (float) $data['amount'] > (float) $fund->limit_amount + 0.01, 422, __('التعزيز يتجاوز سقف العهدة') . ' (' . number_format((float) $fund->limit_amount - $bal, 2) . ')');
            }
            $tx = $this->tx($fund, 'top_up', $data + ['status' => 'approved']);
            $label = __('تعزيز عهدة') . ' — ' . $fund->tr('name');
            $this->post($fund->facility_id, self::PETTY_CASH, 'debit', (float) $tx->amount, $label, 'petty_cash_transaction', $tx->id, $tx->transaction_date);
            $this->post($fund->facility_id, $tx->paid_from, 'credit', (float) $tx->amount, $label, 'petty_cash_transaction', $tx->id, $tx->transaction_date);

            return $tx;
        });
    }

    /** The custodian records an expense; it waits for approval. */
    public function addExpense(PettyCashFund $fund, array $data): PettyCashTransaction
    {
        $total = (float) $data['amount'] + (float) ($data['vat_amount'] ?? 0);
        abort_if($total > $this->fundBalance($fund)['available'] + 0.01, 422, __('المصروف أكبر من رصيد العهدة المتاح') . ' (' . number_format($this->fundBalance($fund)['available'], 2) . ')');

        return $this->tx($fund, 'expense', $data + ['status' => 'pending', 'product_id' => $data['product_id'] ?? $fund->product_id]);
    }

    /** Approve an expense: project cost (Dr cost family / Cr 1160) or company overhead, VAT to 1140. */
    public function approveExpense(PettyCashTransaction $tx): void
    {
        abort_unless($tx->type === 'expense' && $tx->status === 'pending', 422, __('المصروف ليس بانتظار الاعتماد'));
        \App\Services\JournalService::batch(function () use ($tx) {
            self::ensureAccounts($tx->facility_id);
            $label = __('مصروف عهدة') . ' — ' . ($tx->tr('description') ?: $tx->supplier_name);
            $date = $tx->transaction_date->toDateString();
            if ($tx->product_id) {
                $entry = $this->costs->record(Product::findOrFail($tx->product_id), [
                    'cost_type' => $tx->cost_type ?: 'other',
                    'kind' => 'direct',
                    'boq_item_id' => $tx->boq_item_id,
                    'entry_date' => $date,
                    'amount' => $tx->amount,
                    'paid_from' => self::PETTY_CASH,
                    'source_type' => 'petty_cash_transaction',
                    'source_id' => $tx->id,
                    'description' => $label,
                ]);
                $tx->project_cost_entry_id = $entry->id;
            } else {
                $this->post($tx->facility_id, ContractingLedger::code($tx->facility_id, 'overheads'), 'debit', (float) $tx->amount, $label, 'petty_cash_transaction', $tx->id, $date);
                $this->post($tx->facility_id, self::PETTY_CASH, 'credit', (float) $tx->amount, $label, 'petty_cash_transaction', $tx->id, $date);
            }
            $this->post($tx->facility_id, '1140', 'debit', (float) $tx->vat_amount, $label, 'petty_cash_transaction', $tx->id, $date);
            $this->post($tx->facility_id, self::PETTY_CASH, 'credit', (float) $tx->vat_amount, $label, 'petty_cash_transaction', $tx->id, $date);
            $tx->status = 'approved';
            $tx->approved_by = Auth::id();
            $tx->approved_at = now();
            $tx->save();
        });
    }

    public function rejectExpense(PettyCashTransaction $tx): void
    {
        abort_unless($tx->type === 'expense' && $tx->status === 'pending', 422, __('المصروف ليس بانتظار الاعتماد'));
        $tx->update(['status' => 'rejected', 'approved_by' => Auth::id(), 'approved_at' => now()]);
    }

    /** Cash returned by the custodian: Dr cash or bank / Cr 1160. */
    public function returnCash(PettyCashFund $fund, array $data): PettyCashTransaction
    {
        abort_if((float) $data['amount'] > $this->fundBalance($fund)['available'] + 0.01, 422, __('المبلغ أكبر من رصيد العهدة المتاح'));

        return \App\Services\JournalService::batch(function () use ($fund, $data) {
            self::ensureAccounts($fund->facility_id);
            $tx = $this->tx($fund, 'return', $data + ['status' => 'approved']);
            $label = __('إرجاع عهدة') . ' — ' . $fund->tr('name');
            $this->post($fund->facility_id, $tx->paid_from, 'debit', (float) $tx->amount, $label, 'petty_cash_transaction', $tx->id, $tx->transaction_date);
            $this->post($fund->facility_id, self::PETTY_CASH, 'credit', (float) $tx->amount, $label, 'petty_cash_transaction', $tx->id, $tx->transaction_date);

            return $tx;
        });
    }

    private function tx(PettyCashFund $fund, string $type, array $data): PettyCashTransaction
    {
        $tx = PettyCashTransaction::create([
            'facility_id' => $fund->facility_id,
            'petty_cash_fund_id' => $fund->id,
            'type' => $type,
            'transaction_date' => $data['transaction_date'] ?? today()->toDateString(),
            'amount' => round((float) $data['amount'], 2),
            'vat_amount' => round((float) ($data['vat_amount'] ?? 0), 2),
            'cost_type' => $type === 'expense' ? ($data['cost_type'] ?? 'other') : null,
            'product_id' => $type === 'expense' ? ($data['product_id'] ?? null) : null,
            'boq_item_id' => $data['boq_item_id'] ?? null,
            'receipt_number' => $data['receipt_number'] ?? null,
            'supplier_name' => $data['supplier_name'] ?? null,
            'paid_from' => $type === 'expense' ? null : ($data['paid_from'] ?? '1100'),
            'status' => $data['status'],
            'approved_by' => $data['status'] === 'approved' ? Auth::id() : null,
            'approved_at' => $data['status'] === 'approved' ? now() : null,
            'created_by' => Auth::id(),
        ]);
        if (filled($data['description'] ?? null)) {
            $tx->translations()->create(['locale' => app()->getLocale(), 'description' => $data['description']]);
        }

        return $tx;
    }

    // ================================================================= quality & safety

    /** Next sequential number of an incident / NCR within the company (shown as INC-0001, NCR-0001). */
    public static function nextNumber(string $modelClass, int $facilityId): int
    {
        return (int) $modelClass::where('facility_id', $facilityId)->max('number') + 1;
    }

    /** Fill in a checklist: result fails when any check fails; a failure can raise an NCR. */
    public function recordInspection(Product $project, InspectionTemplate $template, array $data): Inspection
    {
        return \App\Services\JournalService::batch(function () use ($project, $template, $data) {
            $answers = $data['answers'] ?? [];
            $items = $template->items;
            $scored = $items->filter(fn ($i) => ($answers[$i->id] ?? 'na') !== 'na');
            $passed = $scored->filter(fn ($i) => $answers[$i->id] === 'pass')->count();
            $result = $scored->contains(fn ($i) => $answers[$i->id] === 'fail') ? 'fail' : 'pass';
            $inspection = Inspection::create([
                'facility_id' => $project->facility_id,
                'product_id' => $project->id,
                'inspection_template_id' => $template->id,
                'boq_item_id' => $data['boq_item_id'] ?? null,
                'inspection_date' => $data['inspection_date'] ?? today()->toDateString(),
                'result' => $result,
                'score' => $scored->count() ? (int) round($passed / $scored->count() * 100) : null,
                'inspector_id' => Auth::id(),
            ]);
            foreach ($items as $item) {
                $inspection->answers()->create(['inspection_template_item_id' => $item->id, 'answer' => in_array($answers[$item->id] ?? 'na', ['pass', 'fail', 'na'], true) ? ($answers[$item->id] ?? 'na') : 'na']);
            }
            if (filled($data['notes'] ?? null)) {
                $inspection->translations()->create(['locale' => app()->getLocale(), 'notes' => $data['notes']]);
            }
            if ($result === 'fail' && !empty($data['raise_ncr'])) {
                $failed = $items->filter(fn ($i) => ($answers[$i->id] ?? null) === 'fail')->map(fn ($i) => '• ' . $i->tr('text'))->implode("\n");
                $this->raiseNcr($project, [
                    'inspection_id' => $inspection->id,
                    'boq_item_id' => $inspection->boq_item_id,
                    'subcontract_id' => $data['subcontract_id'] ?? null,
                    'severity' => 'minor',
                    'due_date' => today()->addDays(7)->toDateString(),
                    'title' => __('عدم مطابقة في فحص') . ': ' . $template->tr('name'),
                    'description' => $failed,
                ]);
            }

            return $inspection;
        });
    }

    public function raiseNcr(Product $project, array $data): Ncr
    {
        $ncr = Ncr::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'number' => self::nextNumber(Ncr::class, $project->facility_id),
            'inspection_id' => $data['inspection_id'] ?? null,
            'boq_item_id' => $data['boq_item_id'] ?? null,
            'subcontract_id' => $data['subcontract_id'] ?? null,
            'raised_date' => $data['raised_date'] ?? today()->toDateString(),
            'due_date' => $data['due_date'] ?? null,
            'severity' => $data['severity'] ?? 'minor',
            'status' => 'open',
            'raised_by' => Auth::id(),
        ]);
        $ncr->translations()->create(['locale' => app()->getLocale(), 'title' => $data['title'], 'description' => $data['description'] ?? null]);

        return $ncr;
    }

    /**
     * Safety figures: incidents by type, days since the last lost-time incident, man-hours
     * (attendance + daily-report labour, 8 h a day) and LTIFR per 200,000 man-hours.
     */
    public function safetyKpis(int $facilityId, ?int $projectId = null): array
    {
        $incidents = SafetyIncident::where('facility_id', $facilityId)->when($projectId, fn ($q) => $q->where('product_id', $projectId))->get();
        $lastLti = $incidents->whereIn('type', ['lost_time', 'fatality'])->max('occurred_at');
        $attendanceDays = DB::table('employee_attendances')->where('facility_id', $facilityId)->where('status', 'present')
            ->when($projectId, fn ($q) => $q->where('product_id', $projectId))->count();
        $hiredDays = (int) DB::table('daily_report_labour as l')->join('daily_reports as r', 'r.id', '=', 'l.daily_report_id')
            ->where('r.facility_id', $facilityId)->when($projectId, fn ($q) => $q->where('r.product_id', $projectId))->sum('l.workers');
        $manHours = ($attendanceDays + $hiredDays) * 8;
        $lti = $incidents->whereIn('type', ['lost_time', 'fatality'])->count();
        $since = $lastLti ? \Carbon\Carbon::parse($lastLti)->startOfDay()->diffInDays(today()) : null;

        return [
            'by_type' => $incidents->groupBy('type')->map->count()->all(),
            'open' => $incidents->where('status', 'open')->count(),
            'lost_days' => (int) $incidents->sum('lost_days'),
            'lti' => $lti,
            'man_hours' => $manHours,
            'ltifr' => $manHours > 0 ? round($lti * 200000 / $manHours, 2) : null,
            'days_since_lti' => $since !== null ? (int) $since : null,
            'total' => $incidents->count(),
        ];
    }

    // ================================================================= warehouses

    /** Quantity on hand per item in a store (null = main store). */
    public function stockIn(int $facilityId, ?int $warehouseId)
    {
        return InventoryMovement::where('facility_id', $facilityId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId), fn ($q) => $q->whereNull('warehouse_id'))
            ->selectRaw('description, unit, SUM(CASE WHEN type = "in" THEN quantity ELSE -quantity END) AS stock')
            ->groupBy('description', 'unit')->orderBy('description')->get()
            ->map(fn ($r) => (object) ['description' => $r->description, 'unit' => $r->unit, 'stock' => round((float) $r->stock, 3)]);
    }

    public function stockOf(int $facilityId, ?int $warehouseId, string $description, ?string $unit): float
    {
        return (float) $this->stockIn($facilityId, $warehouseId)
            ->first(fn ($r) => $r->description === $description && (string) $r->unit === (string) $unit)?->stock;
    }

    /** Move stock between two stores (one out + one in, reason "transfer"). */
    public function transfer(int $facilityId, ?int $from, ?int $to, array $data): void
    {
        abort_if($from === $to, 422, __('اختر مستودعين مختلفين'));
        $have = $this->stockOf($facilityId, $from, $data['description'], $data['unit'] ?? null);
        abort_if((float) $data['quantity'] > $have + 0.0005, 422, __('الكمية أكبر من المتوفر في المستودع') . ' (' . rtrim(rtrim(number_format($have, 3, '.', ''), '0'), '.') . ')');
        \App\Services\JournalService::batch(function () use ($facilityId, $from, $to, $data) {
            foreach ([[$from, 'out'], [$to, 'in']] as [$wh, $type]) {
                InventoryMovement::create([
                    'facility_id' => $facilityId,
                    'warehouse_id' => $wh,
                    'description' => $data['description'],
                    'unit' => $data['unit'] ?? null,
                    'quantity' => $data['quantity'],
                    'type' => $type,
                    'reason' => 'transfer',
                    'notes' => $data['notes'] ?? __('تحويل بين المستودعات'),
                    'created_by' => Auth::id(),
                ]);
            }
        });
    }

    /** Start a count with the system quantity of every item in the store. */
    public function startCount(int $facilityId, ?int $warehouseId, string $date): StockCount
    {
        return \App\Services\JournalService::batch(function () use ($facilityId, $warehouseId, $date) {
            $count = StockCount::create(['facility_id' => $facilityId, 'warehouse_id' => $warehouseId, 'count_date' => $date, 'status' => 'draft', 'created_by' => Auth::id()]);
            foreach ($this->stockIn($facilityId, $warehouseId) as $r) {
                if (abs($r->stock) < 0.0005) {
                    continue;
                }
                $count->lines()->create(['description' => $r->description, 'unit' => $r->unit, 'system_qty' => $r->stock]);
            }

            return $count;
        });
    }

    /** Post a count: every difference becomes an adjustment movement (reason "count"). */
    public function postCount(StockCount $count): int
    {
        abort_unless($count->status === 'draft', 422, __('الجرد مرحل من قبل'));

        return \App\Services\JournalService::batch(function () use ($count) {
            $n = 0;
            foreach ($count->lines as $line) {
                if ($line->counted_qty === null) {
                    continue;
                }
                $diff = round((float) $line->counted_qty - (float) $line->system_qty, 3);
                if (abs($diff) < 0.0005) {
                    continue;
                }
                InventoryMovement::create([
                    'facility_id' => $count->facility_id,
                    'warehouse_id' => $count->warehouse_id,
                    'description' => $line->description,
                    'unit' => $line->unit,
                    'quantity' => abs($diff),
                    'unit_cost' => $line->unit_cost,
                    'type' => $diff > 0 ? 'in' : 'out',
                    'reason' => 'count',
                    'notes' => __('تسوية جرد') . ' #' . $count->id,
                    'created_by' => Auth::id(),
                ]);
                $n++;
            }
            $count->update(['status' => 'posted', 'posted_by' => Auth::id(), 'posted_at' => now()]);

            return $n;
        });
    }
}
