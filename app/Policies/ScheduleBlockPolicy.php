<?php

namespace App\Policies;

use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Staff\Capability;
use App\Models\User;

/**
 * Admin › Beosztás: a bejegyzések és sávok kezelése csak a schedule.manage jog birtokosának.
 */
class ScheduleBlockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Capability::ScheduleManage);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Capability::ScheduleManage);
    }

    public function delete(User $user, ScheduleBlock $block): bool
    {
        return $user->hasPermissionTo(Capability::ScheduleManage);
    }

    /**
     * Az összes tervezet sáv közzététele (K6).
     */
    public function publish(User $user): bool
    {
        return $user->hasPermissionTo(Capability::ScheduleManage);
    }
}
