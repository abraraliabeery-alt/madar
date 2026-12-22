<?php

namespace App\Http\Resources\Integration;

class PaymentCertificateResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $c = $this->resource;

        $data = [
            'id' => $c->id,
            'object' => 'payment_certificate',
            'number' => $c->number,
            'kind' => $c->kind,
            'party' => $c->party,
            'status' => $c->status,
            'project_id' => $c->product_id,
            'contract_id' => $c->contract_id,
            'subcontract_id' => $c->subcontract_id,
            'invoice_id' => $c->invoice_id,
            'period_from' => self::date($c->period_from),
            'period_to' => self::date($c->period_to),
            'cumulative_percent' => $c->cumulative_percent === null ? null : (string) $c->cumulative_percent,
            'gross_to_date' => self::money($c->gross_to_date),
            'previous_gross' => self::money($c->previous_gross),
            'gross_this_period' => self::money($c->gross_this),
            'retention_rate' => $c->retention_rate === null ? null : (string) $c->retention_rate,
            'retention_amount' => self::money($c->retention_amount),
            'advance_recovery' => self::money($c->advance_recovery),
            'net_amount' => self::money($c->net_amount),
            'approved_at' => self::time($c->approved_at),
        ];

        if ($c->relationLoaded('items')) {
            $data['items'] = $c->items->map(fn ($i) => [
                'id' => $i->id,
                'boq_item_id' => $i->boq_item_id,
                'previous_qty' => $i->previous_qty === null ? null : (string) $i->previous_qty,
                'cumulative_qty' => $i->cumulative_qty === null ? null : (string) $i->cumulative_qty,
                'this_qty' => $i->this_qty === null ? null : (string) $i->this_qty,
                'unit_rate' => self::money($i->unit_rate),
                'amount_this_period' => self::money($i->amount_this),
            ])->values();
        }

        return $data + $this->stamps();
    }
}
