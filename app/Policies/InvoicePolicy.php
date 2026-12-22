<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    private function belongsToFacility(User $user, Invoice $invoice): bool
    {
        $facilityId = $invoice->facility_id
            ?? $invoice->contract?->facility_id;

        if ($facilityId !== null) {
            if ($user->facilities()->where('facilities.id', $facilityId)->exists()) {
                return true;
            }

            if ($user->facility_id !== null && (int) $user->facility_id === (int) $facilityId) {
                return true;
            }
        }

        return $invoice->created_by !== null && $invoice->created_by === $user->id;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->hasRole('admin') || $this->belongsToFacility($user, $invoice);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin') || $user->facilities()->exists() || $user->facility_id;
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $user->hasRole('admin') || $this->belongsToFacility($user, $invoice);
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $user->hasRole('admin') || $this->belongsToFacility($user, $invoice);
    }
}
