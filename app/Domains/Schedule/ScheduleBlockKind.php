<?php

namespace App\Domains\Schedule;

/**
 * A beosztás dátumos bejegyzései és sávjai egy táblában (schedule_blocks). A feliratok a TS SCHEDULE_BLOCK_LABELS értékei.
 */
enum ScheduleBlockKind: string
{
    case OpeningOverride = 'opening_override';
    case ShiftOverride = 'shift_override';
    case Break = 'break';
    case Leave = 'leave';
    case Closure = 'closure';
    case OnlineWindow = 'online_window';
    case InternalWindow = 'internal_window';

    public function label(): string
    {
        return match ($this) {
            self::OpeningOverride => 'Eltérő nyitvatartás',
            self::ShiftOverride => 'Egyedi műszak',
            self::Break => 'Szünet',
            self::Leave => 'Szabadság',
            self::Closure => 'Zárás',
            self::OnlineWindow => 'Online sáv',
            self::InternalWindow => 'Belső speciális sáv',
        };
    }
}
