<?php

namespace App\Domains\WaitingRoom;

/**
 * Egy behívás fajtája: első hívás vagy ismétlés (a kijelzőn az ismétlés aktuálissá teszi a kódot).
 */
enum CallKind: string
{
    case Call = 'call';
    case Repeat = 'repeat';
}
