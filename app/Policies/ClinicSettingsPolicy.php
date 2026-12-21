<?php

namespace App\Policies;

use App\Domains\Staff\Capability;
use App\Models\User;

/**
 * A rendelő beállításai közül a kódkiadás szüneteltetése: minden munkatárs kapcsolhatja (K1).
 */
class ClinicSettingsPolicy
{
    public function updateKioskIssuing(User $user): bool
    {
        return $user->hasPermissionTo(Capability::WaitingRoomManage);
    }
}
