<?php

namespace App\Policies;

use App\Models\Offer;
use App\Models\User;

class OfferPolicy extends FacilityOwnedPolicy
{
    public function view(User $user, Offer $offer): bool
    {
        return $this->allowed($user, $offer);
    }

    public function update(User $user, Offer $offer): bool
    {
        return $this->allowed($user, $offer);
    }

    public function delete(User $user, Offer $offer): bool
    {
        return $this->allowed($user, $offer);
    }

    protected function facilityIdOf(\Illuminate\Database\Eloquent\Model $model): ?int
    {
        $id = $model->facility_id ?? $model->product?->facility_id;

        return $id !== null ? (int) $id : null;
    }
}
