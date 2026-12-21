<?php

namespace App\Policies;

use App\Domains\Appointments\Appointment;
use App\Domains\Staff\Capability;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Vizit olvasása és módosítása: a munkatárs csak a saját naptárában, az admin bárhol.
 * Más orvos vizitjére 404 a válasz, hogy a létezése se derüljön ki.
 */
class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): Response
    {
        return $this->ownOrAny($user, $appointment, Capability::AppointmentsViewOwn);
    }

    public function update(User $user, Appointment $appointment): Response
    {
        return $this->ownOrAny($user, $appointment, Capability::AppointmentsManageOwn);
    }

    private function ownOrAny(User $user, Appointment $appointment, Capability $ownCapability): Response
    {
        if ($user->hasPermissionTo(Capability::AppointmentsManageAny)) {
            return Response::allow();
        }

        $isOwn = $user->staff !== null && $user->staff->id === $appointment->staff_id;

        return $isOwn && $user->hasPermissionTo($ownCapability)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
