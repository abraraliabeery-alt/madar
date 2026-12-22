<?php

namespace App\Http\Resources\Integration;

class SupplierResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $s = $this->resource;

        return [
            'id' => $s->id,
            'object' => 'supplier',
            'name' => $s->name,
            'category' => $s->category,
            'contact_person' => $s->contact_person,
            'phone' => $s->phone,
            'email' => $s->email,
            'vat_number' => $s->vat_number,
            'cr_number' => $s->cr_number,
            'iban' => $s->iban,
            'address' => $s->address,
            'payment_terms_days' => $s->payment_terms_days,
            'is_active' => (bool) $s->is_active,
        ] + $this->stamps();
    }
}
