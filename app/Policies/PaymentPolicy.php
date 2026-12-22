<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    private function belongsToFacility(User $user, Payment $payment): bool
    {
        $facilityId = $payment->facility_id
            ?? $payment->invoice?->facility_id
            ?? $payment->contract?->facility_id;

        if ($facilityId !== null) {
            if ($user->facilities()->where('facilities.id', $facilityId)->exists()) {
                return true;
            }

            if ($user->facility_id !== null && (int) $user->facility_id === (int) $facilityId) {
                return true;
            }
        }

        return $payment->created_by !== null && (int) $payment->created_by === (int) $user->id;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->hasRole('admin') || $this->belongsToFacility($user, $payment);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin') || $user->facilities()->exists() || (bool) $user->facility_id;
    }

    public function update(User $user, Payment $payment): bool
    {
        return $user->hasRole('admin') || $this->belongsToFacility($user, $payment);
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $user->hasRole('admin') || $this->belongsToFacility($user, $payment);
    }
}
