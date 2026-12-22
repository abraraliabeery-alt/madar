<?php

namespace App\Http\Resources\Integration;

class PurchaseOrderResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $o = $this->resource;

        return [
            'id' => $o->id,
            'object' => 'purchase_order',
            'reference' => $o->reference,
            'status' => $o->status,
            'supplier_id' => $o->supplier_id,
            'supplier_name' => $o->supplier_display_name,
            'project_id' => $o->product_id,
            'currency' => $o->currency ?: 'SAR',
            'subtotal' => self::money($o->subtotal),
            'tax_rate' => $o->tax_rate === null ? null : (string) $o->tax_rate,
            'tax_amount' => self::money($o->tax_amount),
            'total' => self::money($o->total),
            'due_date' => self::date($o->due_date),
        ] + $this->stamps();
    }
}
