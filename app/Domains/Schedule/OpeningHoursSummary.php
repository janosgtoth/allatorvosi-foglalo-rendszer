<?php

namespace App\Domains\Schedule;

use App\Domains\Availability\BookingRules;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * A gazdi főoldalának nyitvatartása (demó-visszajelzés 12): a heti minta összevont sorokban, alatta a foglalási horizont
 * zárásai és eltérő nyitvatartásai. A nyitvatartásnak nincs páros/páratlan heti változata (csak a műszaknak), ezért a minta egy.
 */
class OpeningHoursSummary
{
    private const WEEKDAYS = [1 => 'hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat', 'vasárnap'];

    private const MONTHS = [1 => 'január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];

    public function __construct(private DayScheduleResolver $resolver, private BookingRules $rules) {}

    /**
     * Az egymást követő, azonos idejű napok egy sorban; nyitvatartás nélkül üres.
     *
     * @return list<array{days: string, hours: string}>
     */
    public function weekly(): array
    {
        $openingHours = OpeningHour::query()->get()->keyBy('weekday');

        if ($openingHours->isEmpty()) {
            return [];
        }

        $rows = [];

        foreach (self::WEEKDAYS as $weekday => $name) {
            $opening = $openingHours->get($weekday);
            $rows[] = [$name, $opening === null ? 'zárva' : self::span((string) $opening->start_time, (string) $opening->end_time)];
        }

        return self::merge($rows, fn (string $first, string $last): string => Str::ucfirst($first === $last ? $first : "{$first}–{$last}"));
    }

    /**
     * A mai naptól a foglalási horizont végéig a teljes rendelőre szóló zárások és eltérő nyitvatartások, naponként a
     * feloldó eredményével (a zárás győz), az egymást követő azonos napok összevonva.
     *
     * @return list<array{days: string, hours: string}>
     */
    public function upcomingExceptions(CarbonInterface $now): array
    {
        ['first' => $first, 'last' => $last] = $this->rules->publicHorizon($now);

        $blocks = ScheduleBlock::query()
            ->whereNull('staff_id')
            ->whereNotNull('published_at')
            ->whereIn('kind', [ScheduleBlockKind::Closure, ScheduleBlockKind::OpeningOverride])
            ->where('starts_on', '<=', $last->toDateString())
            ->where('ends_on', '>=', $first->toDateString())
            ->get();

        if ($blocks->isEmpty()) {
            return [];
        }

        $rows = [];

        foreach ($this->resolver->clinicOpening($first, $last) as $date => $intervals) {
            if (! $blocks->contains(fn (ScheduleBlock $block): bool => $block->starts_on->toDateString() <= $date && $date <= $block->ends_on->toDateString())) {
                continue;
            }

            $hours = array_map(fn (Interval $interval): string => self::span(
                $interval->start->format('H:i'),
                $interval->end->isSameDay($interval->start) ? $interval->end->format('H:i') : '24:00',
            ), $intervals);

            $rows[] = [CarbonImmutable::parse($date), $hours === [] ? 'zárva' : implode(', ', $hours)];
        }

        return self::merge($rows, fn (CarbonImmutable $first, CarbonImmutable $last): string => Str::ucfirst(match (true) {
            $first->equalTo($last) => self::day($first, withMonth: true),
            $first->isSameMonth($last) => self::day($first, withMonth: true, dot: false).'–'.self::day($last),
            default => self::day($first, withMonth: true).' – '.self::day($last, withMonth: true),
        }), consecutiveDays: true);
    }

    /**
     * Az egymás utáni, azonos órájú sorok összevonása; napoknál csak a naptárban is szomszédos napoké.
     *
     * @template T
     *
     * @param  list<array{T, string}>  $rows
     * @param  callable(T, T): string  $label
     * @return list<array{days: string, hours: string}>
     */
    private static function merge(array $rows, callable $label, bool $consecutiveDays = false): array
    {
        $groups = [];

        foreach ($rows as [$key, $hours]) {
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['hours'] === $hours && (! $consecutiveDays || $groups[$last]['last']->addDay()->equalTo($key))) {
                $groups[$last]['last'] = $key;
            } else {
                $groups[] = ['first' => $key, 'last' => $key, 'hours' => $hours];
            }
        }

        return array_map(fn (array $group): array => ['days' => $label($group['first'], $group['last']), 'hours' => $group['hours']], $groups);
    }

    /** "10:00"–"20:00" → "10–20", "09:30"–"12:00" → "9:30–12". */
    private static function span(string $start, string $end): string
    {
        $time = fn (string $value): string => (int) substr($value, 0, 2).(substr($value, 3, 2) === '00' ? '' : ':'.substr($value, 3, 2));

        return $time($start).'–'.$time($end);
    }

    /** „december 24.”, „24.”; tartomány elején pont nélkül („december 24–26.”). */
    private static function day(CarbonImmutable $date, bool $withMonth = false, bool $dot = true): string
    {
        return ($withMonth ? self::MONTHS[$date->month].' ' : '').$date->day.($dot ? '.' : '');
    }
}
