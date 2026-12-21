<?php

namespace App\Policies;

use App\Domains\Catalog\Service;
use App\Domains\Staff\Capability;
use App\Models\User;

/**
 * Admin › Szolgáltatások: a menü megtekintése és kezelése csak a catalog.manage jog birtokosának.
 */
class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Capability::CatalogManage);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Capability::CatalogManage);
    }

    public function update(User $user, Service $service): bool
    {
        return $user->hasPermissionTo(Capability::CatalogManage);
    }

    /**
     * A menü sorrendje (kategóriák és szolgáltatások együtt).
     */
    public function reorder(User $user): bool
    {
        return $user->hasPermissionTo(Capability::CatalogManage);
    }
}
