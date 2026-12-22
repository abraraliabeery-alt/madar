<?php

namespace App\Http\Resources\Integration;

class ProjectResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $p = $this->resource;

        $data = [
            'id' => $p->id,
            'object' => 'project',
            'name' => $p->title,
            'address' => $p->address,
            'is_active' => (bool) ($p->is_active ?? true),
            'lifecycle_stage_id' => $p->lifecycle_stage_id ?? null,
            'latitude' => $p->latitude,
            'longitude' => $p->longitude,
        ];

        // Money summary, only on the single-project endpoint (the controller computes it)
        if (isset($p->integration_financials)) {
            $data['financials'] = $p->integration_financials;
        }

        return $data + $this->stamps();
    }
}
