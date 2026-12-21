<?php

namespace App\Domains\Availability;

use Carbon\CarbonImmutable;

/**
 * Egy foglalható kezdés egy munkatársnál (SlotFinder kimenete).
 */
readonly class Slot
{
    public function __construct(
        public int $staffId,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public int $durationMin,
    ) {}

    /**
     * Pontosan a TS SlotOption, az idő budapesti ISO 8601 időeltolással.
     *
     * @return array{startsAt: string, endsAt: string, staffId: int, durationMin: int}
     */
    public function toArray(): array
    {
        $timezone = config('clinic.timezone');

        return [
            'startsAt' => $this->startsAt->setTimezone($timezone)->toIso8601String(),
            'endsAt' => $this->endsAt->setTimezone($timezone)->toIso8601String(),
            'staffId' => $this->staffId,
            'durationMin' => $this->durationMin,
        ];
    }
}
