<?php

namespace App\Policies;

use App\Domains\Staff\Capability;
use App\Domains\WaitingRoom\Ticket;
use App\Models\User;

/**
 * Jegyműveletek a várólistáról. Az állapotot és a hívásgazdát a zár alatt a TicketActions ellenőrzi.
 */
class TicketPolicy
{
    public function update(User $user, Ticket $ticket): bool
    {
        return $user->hasPermissionTo(Capability::WaitingRoomManage);
    }
}
