<?php

namespace App\Domains\Appointments;

use App\Domains\Schedule\DayScheduleResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Adminjelzés (KOVETELMENYEK 4., K7): azok a függő kérelmek, amelyek beérkezése óta a rendelő legalább két órát volt nyitva.
 * A zárt idő (éjszaka, ebédszünet, zárás) nem számít.
 */
final class PendingRequestAlerts
{
    private const int OPEN_SECONDS = 2 * 60 * 60;

    private const int LOOKBACK_DAYS = 31;

    public function __construct(private DayScheduleResolver $resolver) {}

    /**
     * A legrégebbi elöl. A nyitott idő a beérkezés korábbra tolásával nem csökken, ezért elég egy küszöb: esedékes minden
     * kérelem, amely legkésőbb a küszöbkor érkezett.
     *
     * @return Collection<int, Appointment>
     */
    public function overdue(CarbonImmutable $now): Collection
    {
        $threshold = $this->threshold($now);

        if ($threshold === null) {
            return collect();
        }

        return Appointment::query()
            ->where('status', AppointmentStatus::Pending)
            ->where('created_at', '<=', $threshold->utc()) // a created_at időzóna nélküli UTC
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * A legkésőbbi időpont, amelytől $now-ig a rendelő két órát volt nyitva; a nyitvatartáson visszafelé lépked.
     * shortcut: LOOKBACK_DAYS-nál régebbi nyitott idő nem számít, egy hónapnál hosszabb zárás után a jelzés a nyitásig késik.
     */
    private function threshold(CarbonImmutable $now): ?CarbonImmutable
    {
        $today = $now->setTimezone(config('clinic.timezone'));
        $remaining = self::OPEN_SECONDS;
        $intervals = array_merge(...array_values($this->resolver->clinicOpening($today->subDays(self::LOOKBACK_DAYS), $today)));

        foreach (array_reverse($intervals) as $interval) {
            $end = $interval->end->min($now);
            $seconds = $end->getTimestamp() - $interval->start->getTimestamp();

            if ($seconds >= $remaining) {
                return $end->subSeconds($remaining);
            }

            $remaining -= max(0, $seconds);
        }

        return null;
    }
}
