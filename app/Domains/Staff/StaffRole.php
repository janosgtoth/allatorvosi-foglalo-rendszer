<?php

namespace App\Domains\Staff;

/**
 * A két emberi szerepkör (a TS StaffRole és ROLE_LABELS párja). A két tablet eszközprofil, nem szerepkör.
 */
enum StaffRole: string
{
    case Admin = 'admin';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Staff => 'Munkatárs',
        };
    }

    /**
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return match ($this) {
            self::Admin => Capability::cases(),
            self::Staff => [
                Capability::AppointmentsViewOwn,
                Capability::AppointmentsManageOwn,
                Capability::WaitingRoomManage,
            ],
        };
    }
}
