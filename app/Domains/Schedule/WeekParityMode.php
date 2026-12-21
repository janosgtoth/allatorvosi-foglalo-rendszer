<?php

namespace App\Domains\Schedule;

/**
 * A hétparitás számítása: ISO-hétszám szerint, vagy egy rögzített hétfőtől (annak hete páratlan, K9).
 */
enum WeekParityMode: string
{
    case Iso = 'iso';
    case Anchored = 'anchored';

    public function label(): string
    {
        return match ($this) {
            self::Iso => 'ISO-hétszám szerint',
            self::Anchored => 'Rögzített kezdőhéttől',
        };
    }
}
