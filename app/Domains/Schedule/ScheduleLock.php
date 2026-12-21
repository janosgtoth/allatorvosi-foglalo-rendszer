<?php

namespace App\Domains\Schedule;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A beosztás és a foglalás közös zárolási sorrendje (MUSZAKI-TERV 3.7). Minden író ebben a sorrendben zárol, így nincs holtpont,
 * és a foglalás és a beosztásváltozás közül csak az egyik nyerhet:
 *
 * 1. a rendelői szabályzár: clinicShared() (foglalás, munkatársi beosztásváltozás) vagy clinicExclusive() (globális szabály:
 *    nyitvatartás, teljes rendelős bejegyzés, hétváltás);
 * 2. az érintett munkatársi sorok: staff(...$ids), SELECT … FOR UPDATE, növekvő azonosító szerint.
 *
 * A zárak a tranzakció végéig élnek (pg_advisory_xact_lock, FOR UPDATE), ezért csak futó tranzakcióban hívható.
 * A várakozás idejét a hívó szabja meg (SET LOCAL lock_timeout); lejáratkor a lekérdezés SQLSTATE 55P03-mal hibázik.
 */
class ScheduleLock
{
    /** A rendelői szabályzár rögzített kulcsa. */
    public const CLINIC_KEY = 202612150205;

    public static function clinicShared(): void
    {
        self::assertTransaction();
        DB::select('SELECT pg_advisory_xact_lock_shared(?)', [self::CLINIC_KEY]);
    }

    public static function clinicExclusive(): void
    {
        self::assertTransaction();
        DB::select('SELECT pg_advisory_xact_lock(?)', [self::CLINIC_KEY]);
    }

    public static function staff(int ...$staffIds): void
    {
        self::assertTransaction();

        if ($staffIds !== []) {
            DB::table('staff')->whereIn('id', array_unique($staffIds))->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    private static function assertTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A ScheduleLock csak futó tranzakcióban hívható.');
        }
    }
}
