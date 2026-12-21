<?php

namespace App\Domains\Schedule;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use RuntimeException;

/**
 * A beosztásváltozás meglévő vizitet tenne érvénytelenné; a változás visszagörgetve (KOVETELMENYEK 3.).
 * A lista nem tartalmaz gazdi- és kisállatadatot, csak a vizit pillanatképét.
 *
 * @phpstan-type Conflict array{appointmentId: int, publicId: string, staffId: int, startsAt: string, endsAt: string, serviceName: string, status: AppointmentStatus, reason: string}
 */
class ScheduleConflictException extends RuntimeException
{
    /**
     * @param  array<int, Conflict>  $conflicts  időrendben
     */
    public function __construct(private array $conflicts)
    {
        parent::__construct('A változás '.count($conflicts).' meglévő vizittel ütközik.');
    }

    /**
     * @return array<int, Conflict>
     */
    public function conflicts(): array
    {
        return $this->conflicts;
    }

    /**
     * Az ütközéslista egy sora (ScheduleConflict); az idő budapesti ISO 8601.
     *
     * @return Conflict
     */
    public static function row(Appointment $appointment, string $reason): array
    {
        $timezone = config('clinic.timezone');

        return [
            'appointmentId' => $appointment->id,
            'publicId' => $appointment->public_id,
            'staffId' => $appointment->staff_id,
            'startsAt' => $appointment->starts_at->setTimezone($timezone)->toIso8601String(),
            'endsAt' => $appointment->ends_at->setTimezone($timezone)->toIso8601String(),
            'serviceName' => $appointment->service_name,
            'status' => $appointment->status,
            'reason' => $reason,
        ];
    }
}
