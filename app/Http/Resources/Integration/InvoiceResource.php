<?php

namespace App\Http\Resources\Integration;

class InvoiceResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $i = $this->resource;

        return [
            'id' => $i->id,
            'object' => 'invoice',
            'number' => $i->invoice_number,
            'type' => $i->invoice_type,
            'kind' => $i->invoice_kind,
            'status' => $i->status,
            'contract_id' => $i->contract_id,
            'currency' => 'SAR',
            'amount' => self::money($i->amount),
            'discount_amount' => self::money($i->discount_amount),
            'late_fee_amount' => self::money($i->late_fee_amount),
            'tax_category' => $i->tax_category,
            'tax_rate' => $i->tax_rate === null ? null : (string) (float) $i->tax_rate,
            'tax_amount' => self::money($i->tax_amount),
            'total' => self::money($i->net_amount ?? $i->amount),
            'paid_amount' => self::money($i->paid_amount),
            'remaining_amount' => self::money($i->remaining_amount),
            'due_date' => self::date($i->due_date),
            'buyer' => [
                'name' => $i->buyer_name,
                'vat_number' => $i->buyer_vat_number,
                'cr_number' => $i->buyer_cr_number,
                'address' => $i->buyer_address,
            ],
            'notes' => $i->notes,
            'zatca' => ['uuid' => $i->zatca_uuid, 'status' => $i->zatca_status],
        ] + $this->stamps();
    }
}
