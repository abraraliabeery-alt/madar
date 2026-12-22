<?php

namespace App\Http\Resources\Integration;

/** Read-only employee view. Identity documents and bank details are left out on purpose. */
class EmployeeResource extends IntegrationResource
{
    public function toArray($request): array
    {
        $e = $this->resource;

        return [
            'id' => $e->id,
            'object' => 'employee',
            'employee_number' => $e->employee_number,
            'name' => $e->name,
            'phone' => $e->phone,
            'nationality' => $e->nationality,
            'project_id' => $e->product_id,
            'hire_date' => self::date($e->hire_date),
            'contract_type' => $e->contract_type,
            'contract_end_date' => self::date($e->contract_end_date),
            'status' => $e->status,
            'termination_date' => self::date($e->termination_date),
        ] + $this->stamps();
    }
}
