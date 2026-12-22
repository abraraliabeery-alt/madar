<?php

namespace App\Policies;

use App\Models\ChartOfAccount;
use App\Models\User;

class ChartOfAccountPolicy extends FacilityOwnedPolicy
{
    public function view(User $user, ChartOfAccount $chartOfAccount): bool
    {
        return $this->allowed($user, $chartOfAccount);
    }

    public function update(User $user, ChartOfAccount $chartOfAccount): bool
    {
        return $this->allowed($user, $chartOfAccount);
    }

    public function delete(User $user, ChartOfAccount $chartOfAccount): bool
    {
        return $this->allowed($user, $chartOfAccount);
    }
}
