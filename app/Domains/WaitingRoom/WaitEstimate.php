<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\Interval;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;

/**
 * A gazdi telefonos várakozási becslése (05/13). Csak becslés: a sorrendről a személyzet dönt (KOVETELMENYEK 3.).
 *
 * Előtte áll minden mai várakozó jegy, amely előbb érkezett, mindkét orvosé; két előjegyzett jegy közül a korábbi
 * tervezett kezdésű is, ha később érkezett. Idő = előtte állók × mai átlagos ellátás (első behívástól a lezárásig)
 * ÷ a most dolgozó munkatársak; előjegyzett jegynél legalább a kezdésig hátralévő idő.
 */
final class WaitEstimate
{
    public function __construct(private DayScheduleResolver $resolver) {}

    /**
     * Null, ha a jegy nem mai várakozó.
     *
     * @return array{ahead: int, expected: string}|null
     */
    public function for(Ticket $ticket, CarbonImmutable $now): ?array
    {
        $now = $now->setTimezone(config('clinic.timezone'));
        $today = $now->toDateString();

        $waiting = Ticket::query()
            ->leftJoin('appointments', 'appointments.id', '=', 'tickets.appointment_id')
            ->where('tickets.service_date', $today)
            ->where('tickets.status', TicketStatus::Waiting)
            ->toBase()
            ->get(['tickets.id', 'tickets.arrived_at', 'appointments.starts_at'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'arrivedAt' => CarbonImmutable::parse($row->arrived_at),
                'startsAt' => $row->starts_at !== null ? CarbonImmutable::parse($row->starts_at) : null,
            ]);

        $mine = $waiting->firstWhere('id', $ticket->id);

        if ($mine === null) {
            return null;
        }

        $ahead = $waiting->filter(fn (array $other): bool => $other['id'] !== $mine['id'] && (
            $other['arrivedAt']->lessThan($mine['arrivedAt'])
            || ($other['arrivedAt']->equalTo($mine['arrivedAt']) && $other['id'] < $mine['id'])
            || ($other['startsAt'] !== null && $mine['startsAt'] !== null && $other['startsAt']->lessThan($mine['startsAt']))
        ))->count();

        $minutes = $ahead * $this->averageMinutes($today) / $this->workingStaff($now);

        if ($mine['startsAt'] !== null) {
            $minutes = max($minutes, $now->diffInMinutes($mine['startsAt'], false));
        }

        return ['ahead' => $ahead, 'expected' => self::band($minutes)];
    }

    /** „néhány percen belül” 5 perc alatt; különben ötpercesre lefelé kerekített, tízperces sáv. */
    public static function band(float $minutes): string
    {
        if ($minutes < 5) {
            return 'néhány percen belül';
        }

        $from = (int) (floor($minutes / 5) * 5);

        return 'kb. '.$from.'–'.($from + 10).' perc';
    }

    /** A mai lezárt jegyek átlagos ideje az első behívástól a lezárásig (a done végállapot, így az updated_at a lezárás ideje). */
    private function averageMinutes(string $today): float
    {
        $average = Ticket::query()
            ->toBase()
            ->where('service_date', $today)
            ->where('status', TicketStatus::Done)
            ->selectRaw('avg(extract(epoch from tickets.updated_at - (select min(called_at) from call_events where call_events.ticket_id = tickets.id))) / 60 as minutes')
            ->value('minutes');

        return $average !== null ? (float) $average : (float) config('clinic.waiting_room.estimate_fallback_minutes');
    }

    /** A beosztás szerint most dolgozó aktív munkatársak száma, legalább 1. */
    private function workingStaff(CarbonImmutable $now): int
    {
        $schedules = $this->resolver->forStaff(Staff::query()->where('active', true)->get(), $now, $now);

        return max(1, collect($schedules)->filter(
            fn (array $days): bool => collect($days[$now->toDateString()]->working)
                ->contains(fn (Interval $interval): bool => $interval->overlaps($now, $now->addSecond())),
        )->count());
    }
}
