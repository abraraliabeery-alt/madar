<?php

namespace App\Policies;

use App\Models\AccountingEntry;
use App\Models\User;

class AccountingEntryPolicy extends FacilityOwnedPolicy
{
    public function view(User $user, AccountingEntry $accountingEntry): bool
    {
        return $this->allowed($user, $accountingEntry);
    }

    public function update(User $user, AccountingEntry $accountingEntry): bool
    {
        return $this->allowed($user, $accountingEntry);
    }

    public function delete(User $user, AccountingEntry $accountingEntry): bool
    {
        return $this->allowed($user, $accountingEntry);
    }

    public function reverse(User $user, AccountingEntry $accountingEntry): bool
    {
        return $this->allowed($user, $accountingEntry);
    }
}
