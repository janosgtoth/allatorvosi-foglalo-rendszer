<?php

namespace App\Domains\Appointments\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A kért kezdés nem foglalható. A 04 erre friss időpontlistát mutat, megőrzött adatlappal.
 * Az üzenet nem hordoz gazdi- vagy kisállatadatot.
 */
final class SlotUnavailable extends RuntimeException
{
    /** A kezdés nincs a SlotFinder kínálatában. */
    public static function notOffered(): self
    {
        return new self('Ez az időpont már nem foglalható. Kérjük, válasszon másikat!');
    }

    /** A no_staff_overlap kényszer (SQLSTATE 23P01) fogta meg. */
    public static function taken(?Throwable $previous = null): self
    {
        return new self('Ezt az időpontot közben lefoglalták. Kérjük, válasszon másikat!', 0, $previous);
    }

    /** Lejárt a zárra várás (SQLSTATE 55P03). */
    public static function busy(?Throwable $previous = null): self
    {
        return new self('Az időpontot most nem sikerült lefoglalni, mert közben más módosítás történik. Kérjük, próbálja újra!', 0, $previous);
    }

    /** Közben változott a vizit hossza vagy jóváhagyási módja. */
    public static function serviceChanged(): self
    {
        return new self('A vizit adatai közben megváltoztak. Kérjük, válasszon újra időpontot!');
    }

    /** Azonos beküldési kulcs, eltérő törzs. */
    public static function keyReused(): self
    {
        return new self('Ezt a foglalást már elküldte más adatokkal. Kérjük, válasszon újra időpontot!');
    }
}
