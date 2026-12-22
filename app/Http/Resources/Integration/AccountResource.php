<?php

namespace App\Http\Resources\Integration;

class AccountResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $a = $this->resource;

        return [
            'id' => $a->id,
            'object' => 'account',
            'code' => $a->account_code,
            'name_ar' => $a->account_name_ar,
            'name_en' => $a->account_name_en,
            'type' => $a->account_type,
            'category' => $a->account_category,
            'normal_balance' => $a->normal_balance,
            'parent_id' => $a->parent_account_id,
            'level' => $a->level,
            'is_active' => (bool) $a->is_active,
            'opening_balance' => self::money($a->opening_balance),
        ] + $this->stamps();
    }
}
