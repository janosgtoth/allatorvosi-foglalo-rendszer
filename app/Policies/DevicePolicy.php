<?php

namespace App\Policies;

use App\Domains\Operations\Device;
use App\Domains\Staff\Capability;
use App\Models\User;

/**
 * Admin › Eszközök: párosítás indítása, megszakítása és visszavonása csak a devices.manage jog birtokosának.
 */
class DevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Capability::DevicesManage);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Capability::DevicesManage);
    }

    public function update(User $user, Device $device): bool
    {
        return $user->hasPermissionTo(Capability::DevicesManage);
    }

    public function delete(User $user, Device $device): bool
    {
        return $user->hasPermissionTo(Capability::DevicesManage);
    }
}
