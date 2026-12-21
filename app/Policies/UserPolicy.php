<?php

namespace App\Policies;

use App\Domains\Staff\Capability;
use App\Models\User;

/**
 * Fiókkezelés (Admin › Fiókok): csak az accounts.manage jog birtokosa.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Capability::AccountsManage);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Capability::AccountsManage);
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasPermissionTo(Capability::AccountsManage);
    }
}
