<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderTranslation;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

/** Creating purchase orders (typed by hand or awarded from a request for quotation). */
class ProcurementService
{
    /**
     * $data: title, description?, supplier_facility_id?, supplier_id?, supplier_name?, supplier_phone?, product_id?, due_date?, tax_rate?
     * $items: [description, unit?, quantity, unit_price]
     */
    public function createOrder(int $facilityId, array $data, array $items): PurchaseOrder
    {
        return DB::transaction(function () use ($facilityId, $data, $items) {
            $subtotal = 0;
            $lines = collect($items)->map(function ($it) use (&$subtotal) {
                $total = round((float) $it['quantity'] * (float) $it['unit_price'], 2);
                $subtotal += $total;

                return ['description' => $it['description'], 'unit' => $it['unit'] ?? null, 'quantity' => $it['quantity'], 'unit_price' => $it['unit_price'], 'total' => $total];
            });

            $taxRate = (float) ($data['tax_rate'] ?? 15);
            $tax = round($subtotal * $taxRate / 100, 2);

            // A supplier from the register: its name and phone are copied onto the order as they are today
            $local = !empty($data['supplier_id']) ? Supplier::where('facility_id', $facilityId)->findOrFail($data['supplier_id']) : null;
            $platform = empty($data['supplier_facility_id']) ? null : (int) $data['supplier_facility_id'];

            $po = PurchaseOrder::create([
                'facility_id' => $facilityId,
                'supplier_facility_id' => $platform,
                'supplier_id' => $platform ? null : $local?->id,
                'supplier_name' => $platform ? null : ($local?->name ?? ($data['supplier_name'] ?? null)),
                'supplier_phone' => $platform ? null : ($local?->phone ?? ($data['supplier_phone'] ?? null)),
                'product_id' => $data['product_id'] ?? null,
                'reference' => 'PO-' . str_pad((string) (PurchaseOrder::max('id') + 1), 5, '0', STR_PAD_LEFT),
                'status' => 'draft',
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax_amount' => $tax,
                'total' => $subtotal + $tax,
                'due_date' => $data['due_date'] ?? null,
            ]);

            PurchaseOrderTranslation::create([
                'purchase_order_id' => $po->id,
                'locale' => 'ar',
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ]);

            foreach ($lines as $line) {
                PurchaseOrderItem::create($line + ['purchase_order_id' => $po->id]);
            }

            return $po;
        });
    }
}
