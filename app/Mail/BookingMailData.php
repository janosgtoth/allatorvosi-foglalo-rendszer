<?php

namespace App\Mail;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A foglalási levelek adatai. A panasz szövege szándékosan nem része: soha nem kerülhet levélbe.
 */
final readonly class BookingMailData
{
    public function __construct(
        public string $ownerName,
        public string $petName,
        public string $serviceName,
        public CarbonInterface $startsAt,
        public int $durationMinutes,
        public string $staffName,
    ) {}

    /** Például „2027. január 13., szerda 16:00”, a rendelő helyi idejében. */
    public static function formatDateTime(CarbonInterface $at): string
    {
        return self::local($at)->isoFormat('YYYY. MMMM D., dddd H:mm');
    }

    /** Például „2027. január 13., szerda 16:00”. */
    public function startsAtLabel(): string
    {
        return self::formatDateTime($this->startsAt);
    }

    /** Például „2027. január 13., szerda 16:00–16:30”. */
    public function timeRangeLabel(): string
    {
        return $this->startsAtLabel().'–'.self::local($this->startsAt)->addMinutes($this->durationMinutes)->format('G:i');
    }

    private static function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(config('clinic.timezone'))->settings(['locale' => 'hu']);
    }
}
