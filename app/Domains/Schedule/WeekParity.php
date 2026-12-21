<?php

namespace App\Domains\Schedule;

/**
 * Melyik héten él egy műszakszabály. A hét paritását a WeekParityCalendar adja (Odd vagy Even).
 */
enum WeekParity: string
{
    case Every = 'every';
    case Odd = 'odd';
    case Even = 'even';

    public function label(): string
    {
        return match ($this) {
            self::Every => 'minden héten',
            self::Odd => 'páratlan héten',
            self::Even => 'páros héten',
        };
    }
}
