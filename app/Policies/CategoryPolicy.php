<?php

namespace App\Policies;

use App\Domains\Catalog\Category;
use App\Domains\Staff\Capability;
use App\Models\User;

/**
 * Admin › Szolgáltatások: kategória és almenü kezelése csak a catalog.manage jog birtokosának.
 */
class CategoryPolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Capability::CatalogManage);
    }

    public function update(User $user, Category $category): bool
    {
        return $user->hasPermissionTo(Capability::CatalogManage);
    }
}
