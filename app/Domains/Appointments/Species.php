<?php

namespace App\Domains\Appointments;

/**
 * Az új állat fajának kezdő listája (KOVETELMENYEK 4.3; TS Species).
 */
enum Species: string
{
    case Dog = 'dog';
    case Cat = 'cat';
    case Rabbit = 'rabbit';
    case SmallRodent = 'small_rodent';
    case Other = 'other';
}
