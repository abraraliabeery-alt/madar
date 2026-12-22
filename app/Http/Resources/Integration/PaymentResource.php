<?php

namespace App\Http\Resources\Integration;

class PaymentResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'object' => 'payment',
            'invoice_id' => $p->invoice_id,
            'contract_id' => $p->contract_id,
            'status' => method_exists($p, 'rawStatus') ? $p->rawStatus() : $p->status,
            'method' => $p->payment_method,
            'amount' => self::money($p->amount),
            'currency' => 'SAR',
            'payment_date' => self::date($p->payment_date),
            'reference_number' => $p->reference_number,
            'bank_name' => $p->bank_name,
            'check_number' => $p->check_number,
            'transaction_id' => $p->transaction_id,
            'notes' => $p->notes,
        ] + $this->stamps();
    }
}
