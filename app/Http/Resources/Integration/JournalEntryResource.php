<?php

namespace App\Http\Resources\Integration;

class JournalEntryResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $j = $this->resource;

        $data = [
            'id' => $j->id,
            'object' => 'journal_entry',
            'number' => $j->number,
            'entry_date' => self::date($j->entry_date),
            'description' => $j->description,
            'source' => $j->source,
            'status' => $j->status,
            'reference_type' => $j->reference_type,
            'reference_id' => $j->reference_id,
            'cost_center_id' => $j->cost_center_id,
            'total_debit' => self::money($j->total_debit),
            'total_credit' => self::money($j->total_credit),
            'reversal_of_id' => $j->reversal_of_id,
            'reversed_by_id' => $j->reversed_by_id,
            'posted_at' => self::time($j->posted_at),
        ];

        if ($j->relationLoaded('lines')) {
            $data['lines'] = $j->lines->map(fn ($l) => [
                'id' => $l->id,
                'account_id' => $l->account_id,
                'account_code' => $l->relationLoaded('account') ? $l->account?->account_code : null,
                'side' => $l->entry_type,
                'amount' => self::money($l->amount),
                'description' => $l->description,
                'cost_center_id' => $l->cost_center_id,
                'contract_id' => $l->contract_id,
            ])->values();
        }

        return $data + $this->stamps();
    }
}
