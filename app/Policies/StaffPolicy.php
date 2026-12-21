<?php

namespace App\Policies;

use App\Domains\Staff\Capability;
use App\Domains\Staff\Staff;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Egy munkatárs napi naptára: a sajátja, vagy adminnak bárkié. Másnak 404, mint a vizitnél.
 */
class StaffPolicy
{
    public function viewCalendar(User $user, Staff $staff): Response
    {
        if ($user->hasPermissionTo(Capability::AppointmentsManageAny)) {
            return Response::allow();
        }

        return $staff->user_id === $user->id && $user->hasPermissionTo(Capability::AppointmentsViewOwn)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Kézi foglalás a munkatárs naptárába: a sajátjába manage-own joggal, adminnak bárkiébe. Másnak 404.
     */
    public function book(User $user, Staff $staff): Response
    {
        if ($user->hasPermissionTo(Capability::AppointmentsManageAny)) {
            return Response::allow();
        }

        return $staff->user_id === $user->id && $user->hasPermissionTo(Capability::AppointmentsManageOwn)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
