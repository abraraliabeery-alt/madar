<?php

namespace App\Http\Resources\Integration;

class CustomerResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $t = $this->resource;

        return [
            'id' => $t->id,
            'object' => 'customer',
            'name' => $t->name,
            'is_company' => (bool) $t->is_company,
            'contact_person' => $t->contact_person,
            'phone' => $t->phone,
            'email' => $t->email,
            'national_id' => $t->national_id,
            'address' => $t->address,
            'is_active' => (bool) $t->is_active,
            'user_id' => $t->user_id,
        ] + $this->stamps();
    }
}
