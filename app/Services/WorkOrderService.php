<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Support\FacilityAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The life of a production order: each move is checked against its status and the person's permission, and logged. */
class WorkOrderService
{
    /** action => [allowed from-statuses, to-status, permission, label, note required] */
    public const ACTIONS = [
        'release' => [['draft'], 'released', 'workorders.edit', 'إصدار للمصنع', false],
        'start' => [['released'], 'in_production', 'workorders.factory', 'بدء الإنتاج', false],
        'to_quality' => [['in_production'], 'quality_check', 'workorders.factory', 'إرسال لفحص الجودة', false],
        'quality_pass' => [['quality_check'], 'completed', 'workorders.quality', 'اعتماد الجودة', false],
        'quality_fail' => [['quality_check'], 'in_production', 'workorders.quality', 'رفض الجودة وإعادة للإنتاج', true],
        'deliver' => [['completed'], 'delivered', 'workorders.edit', 'تسليم للعميل', false],
        'cancel' => [['draft', 'released'], 'cancelled', 'workorders.edit', 'إلغاء الأمر', true],
    ];

    /** move => label. issue takes material out to the order; return brings it back; remnant logs leftover usable pieces */
    public const MATERIAL_MOVES = [
        'issue' => 'صرف مواد',
        'return' => 'إرجاع للمخزن',
        'remnant' => 'تسجيل بواق',
    ];

    public static function materialLabel(string $move): string
    {
        return __(self::MATERIAL_MOVES[$move] ?? $move);
    }

    /** How much of a material is on hand (per warehouse when the company uses warehouses). */
    public function availableStock(int $facilityId, ?int $warehouseId, string $description, ?string $unit): float
    {
        if (\App\Models\Warehouse::where('facility_id', $facilityId)->exists()) {
            return (float) app(\App\Services\SiteOperationsService::class)->stockOf($facilityId, $warehouseId, $description, $unit);
        }

        return (float) (\App\Models\InventoryMovement::where('facility_id', $facilityId)
            ->where('description', $description)
            ->where(fn ($q) => $q->where('unit', $unit ?? '')->orWhereNull('unit'))
            ->selectRaw('sum(case when type = "in" then quantity else -quantity end) as s')
            ->value('s') ?? 0);
    }

    /** Weighted-average cost the company paid for this material (estimate used by recipes). */
    public static function averageStockCost(int $facilityId, string $description, ?string $unit): ?float
    {
        $row = \App\Models\InventoryMovement::where('facility_id', $facilityId)->where('type', 'in')
            ->where('description', $description)
            ->where(fn ($w) => $w->where('unit', $unit ?? '')->orWhereNull('unit'))
            ->whereNotNull('unit_cost')
            ->selectRaw('sum(quantity * unit_cost) v, sum(quantity) q')->first();

        return $row && (float) $row->q > 0 ? round((float) $row->v / (float) $row->q, 4) : null;
    }

    /** Materials issued to / returned from this order. */
    public function materials(WorkOrder $order)
    {
        return $order->materials()->with(['creator', 'warehouse.translations'])->latest('id')->get();
    }

    public function recordMaterial(WorkOrder $order, string $move, string $description, ?string $unit, float $quantity, ?int $warehouseId, User $user, ?string $note, ?float $unitCost = null): \App\Models\InventoryMovement
    {
        if (!isset(self::MATERIAL_MOVES[$move])) {
            throw ValidationException::withMessages(['move' => __('إجراء غير معروف')]);
        }

        return DB::transaction(function () use ($order, $move, $description, $unit, $quantity, $warehouseId, $user, $note, $unitCost) {
            $locked = WorkOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (!FacilityAccess::can($user, 'workorders.factory')) {
                throw ValidationException::withMessages(['move' => __('ليست لديك صلاحية هذا الإجراء')]);
            }
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['quantity' => __('أدخل كمية أكبر من صفر')]);
            }
            if ($move === 'issue') {
                // serialise stock checks of the company: two issues at once must not both see the same stock
                \App\Models\Facility::whereKey($locked->facility_id)->lockForUpdate()->value('id');
                if ($locked->status !== 'in_production') {
                    throw ValidationException::withMessages(['move' => __('الصرف يتم والأمر قيد الإنتاج فقط')]);
                }
                $stock = $this->availableStock($locked->facility_id, $warehouseId, $description, $unit);
                if ($stock < $quantity) {
                    throw ValidationException::withMessages(['quantity' => __('الكمية المصروفة تتجاوز المخزون المتاح') . ' (' . rtrim(rtrim(number_format($stock, 3, '.', ''), '0'), '.') . ')']);
                }
            } else {
                if (!in_array($locked->status, ['in_production', 'quality_check', 'completed', 'delivered'], true)) {
                    throw ValidationException::withMessages(['move' => __('لا يمكن الإرجاع أو تسجيل البواقي والأمر في حالته الحالية')]);
                }
                // you cannot bring back more than this order took
                $net = $this->netIssued($locked, $description, $unit, $warehouseId);
                if ($net < $quantity) {
                    throw ValidationException::withMessages(['quantity' => __('الكمية أكبر من المصروف لهذا الأمر') . ' (' . rtrim(rtrim(number_format($net, 3, '.', ''), '0'), '.') . ')']);
                }
                // what came back is valued at what this order paid for it
                $unitCost ??= $this->averageIssueCost($locked, $description, $unit);
            }

            $movement = \App\Models\InventoryMovement::create([
                'facility_id' => $locked->facility_id,
                'work_order_id' => $locked->id,
                'warehouse_id' => $warehouseId,
                'description' => $description,
                'unit' => $unit,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'type' => $move === 'issue' ? 'out' : 'in',
                'reason' => $move,
                'notes' => $note,
                'created_by' => $user->id,
            ]);
            $this->postMaterialCost($movement, $locked);

            return $movement;
        });
    }

    /** Weighted-average cost of what this order was issued of this material (null when nothing was priced). */
    private function averageIssueCost(WorkOrder $order, string $description, ?string $unit): ?float
    {
        $row = \App\Models\InventoryMovement::where('work_order_id', $order->id)->where('type', 'out')
            ->where('description', $description)->whereNotNull('unit_cost')
            ->where(fn ($w) => $w->where('unit', $unit ?? '')->orWhereNull('unit'))
            ->selectRaw('sum(quantity * unit_cost) v, sum(quantity) q')->first();

        return $row && (float) $row->q > 0 ? round((float) $row->v / (float) $row->q, 4) : null;
    }

    /** Priced movements hit the ledger: an issue moves stock value into materials cost, a return moves it back. */
    private function postMaterialCost(\App\Models\InventoryMovement $movement, WorkOrder $order): void
    {
        $value = round((float) $movement->quantity * (float) ($movement->unit_cost ?? 0), 2);
        if ($value <= 0) {
            return;
        }
        $facilityId = (int) $order->facility_id;
        \App\Models\ChartOfAccount::ensure($facilityId, '1500', 'المخزون', 'Inventory', 'asset', 'current_asset', 'debit');
        \App\Models\ChartOfAccount::ensure($facilityId, '5200', 'تكلفة المواد', 'Materials cost', 'expense', 'cost_of_sales', 'debit');

        $label = __(self::MATERIAL_MOVES[$movement->reason] ?? 'صرف مواد') . ' — ' . $order->number . ' (' . $movement->description . ')';
        $issue = $movement->type === 'out';
        \App\Services\JournalService::postLines($facilityId, today(), $label, [
            ['account_code' => $issue ? '5200' : '1500', 'debit' => $value],
            ['account_code' => $issue ? '1500' : '5200', 'credit' => $value],
        ], ['reference_type' => 'inventory_movement', 'reference_id' => $movement->id, 'created_by' => $movement->created_by]);

        // An order bound to a contracting project feeds its materials cost into
        // the project cost report (no journal here: the movement already posted it).
        if ($order->product_id && ($project = \App\Models\Product::where('facility_id', $facilityId)->find($order->product_id))) {
            app(\App\Services\ProjectCostService::class)->record($project, [
                'cost_type' => 'materials',
                'kind' => 'direct',
                'amount' => $issue ? $value : -$value,
                'quantity' => $issue ? $movement->quantity : -$movement->quantity,
                'description' => $label,
                'source_type' => 'inventory_movement',
                'source_id' => $movement->id,
            ]);
        }
    }

    private function netIssued(WorkOrder $order, string $description, ?string $unit, ?int $warehouseId): float
    {
        $q = \App\Models\InventoryMovement::where('work_order_id', $order->id)->where('description', $description)
            ->where(fn ($w) => $w->where('unit', $unit ?? '')->orWhereNull('unit'));
        $warehouseId === null ? $q->whereNull('warehouse_id') : $q->where('warehouse_id', $warehouseId);

        return (float) ($q->selectRaw('sum(case when type = "out" then quantity else -quantity end) as s')->value('s') ?? 0);
    }

    public static function label(string $action): string
    {
        return __(self::ACTIONS[$action][3] ?? $action);
    }

    public function available(WorkOrder $order, ?User $user): array
    {
        return collect(self::ACTIONS)
            ->filter(fn ($a) => in_array($order->status, $a[0], true) && FacilityAccess::can($user, $a[2]))
            ->keys()->all();
    }

    public function transition(WorkOrder $order, string $action, User $user, ?string $note = null): WorkOrder
    {
        if (!isset(self::ACTIONS[$action])) {
            throw ValidationException::withMessages(['action' => __('إجراء غير معروف')]);
        }
        [$from, $to, $permission, , $noteRequired] = self::ACTIONS[$action];

        return DB::transaction(function () use ($order, $action, $user, $note, $from, $to, $permission, $noteRequired) {
            $locked = WorkOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (!FacilityAccess::can($user, $permission)) {
                throw ValidationException::withMessages(['action' => __('ليست لديك صلاحية هذا الإجراء')]);
            }
            if (!in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['action' => __('لا يمكن تنفيذ هذا الإجراء والأمر في حالته الحالية')]);
            }
            if ($noteRequired && blank($note)) {
                throw ValidationException::withMessages(['note' => __('اكتب السبب')]);
            }
            if ($action === 'release' && !$locked->items()->exists()) {
                throw ValidationException::withMessages(['action' => __('أضف بندا واحدا على الأقل قبل الإصدار')]);
            }
            if ($action === 'to_quality' && $locked->items()->get()->contains(fn ($i) => (float) $i->produced_qty + 0.0005 < (float) $i->quantity)) {
                throw ValidationException::withMessages(['action' => __('لم تكتمل كميات كل البنود بعد')]);
            }

            $before = $locked->status;
            $locked->update([
                'status' => $to,
                'started_at' => $action === 'start' ? now() : $locked->started_at,
                'completed_at' => $action === 'quality_pass' ? now() : $locked->completed_at,
            ]);
            $locked->events()->create(['action' => $action, 'from_status' => $before, 'to_status' => $to, 'user_id' => $user->id, 'note' => $note]);

            return $locked;
        });
    }

    /** Report a produced quantity of one line (never beyond what was ordered). */
    public function logProduction(WorkOrder $order, int $itemId, float $quantity, User $user, ?string $note = null): WorkOrderItem
    {
        return DB::transaction(function () use ($order, $itemId, $quantity, $user, $note) {
            $locked = WorkOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (!FacilityAccess::can($user, 'workorders.factory')) {
                throw ValidationException::withMessages(['quantity' => __('ليست لديك صلاحية هذا الإجراء')]);
            }
            if ($locked->status !== 'in_production') {
                throw ValidationException::withMessages(['quantity' => __('الإنتاج يسجل والأمر قيد الإنتاج فقط')]);
            }
            $item = $locked->items()->whereKey($itemId)->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['item_id' => __('البند غير موجود في هذا الأمر')]);
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['quantity' => __('أدخل كمية أكبر من صفر')]);
            }
            if ($quantity > $item->remaining() + 0.0005) {
                throw ValidationException::withMessages(['quantity' => __('الكمية أكبر من المتبقي في هذا البند') . ' (' . rtrim(rtrim(number_format($item->remaining(), 3, '.', ''), '0'), '.') . ')']);
            }

            $item->update(['produced_qty' => round((float) $item->produced_qty + $quantity, 3)]);
            $locked->productions()->create(['work_order_item_id' => $item->id, 'quantity' => $quantity, 'user_id' => $user->id, 'note' => $note]);

            return $item->fresh();
        });
    }
}
