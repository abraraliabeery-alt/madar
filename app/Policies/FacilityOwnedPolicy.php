<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared rules for records that belong to a facility (facility_id column):
 * admins, members of that facility, or the record's creator may access them.
 */
abstract class FacilityOwnedPolicy
{
    protected function facilityIdOf(Model $model): ?int
    {
        return $model->facility_id !== null ? (int) $model->facility_id : null;
    }

    protected function belongsToFacility(User $user, Model $model): bool
    {
        $facilityId = $this->facilityIdOf($model);

        if ($facilityId !== null) {
            if ($user->facilities()->where('facilities.id', $facilityId)->exists()) {
                return true;
            }

            if ($user->facility_id !== null && (int) $user->facility_id === $facilityId) {
                return true;
            }

            // A record of a facility the user isn't a member of stays closed, even if they created it once
            return false;
        }

        return $model->created_by !== null && (int) $model->created_by === (int) $user->id;
    }

    protected function allowed(User $user, Model $model): bool
    {
        return $user->hasRole('admin') || $this->belongsToFacility($user, $model);
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin') || $user->facilities()->exists() || (bool) $user->facility_id;
    }
}
