<?php

namespace App\Domains\Schedule;

use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A beosztás egyetlen feloldója (KOVETELMENYEK 3.; MUSZAKI-TERV 3.2–3.4): ugyanez számol kereséskor és az írási tranzakcióban.
 *
 * Egy helyi napra: nyitvatartás (eltéréssel, zárással) ∩ műszak (egyedi műszakkal, szabadsággal) − szünet, szabadság, zárás;
 * ebből a közzétett belső sávok (céljukkal), és a közzétett online sáv a belső sávok nélkül. A szabályokat tartományonként
 * egyszer tölti be. A számítás helyi percekben (0–1440) fut, az időponttá alakítás a végén, így az óraátállítás napja is helyes.
 *
 * A bemeneti dátumoknak csak a naptári napja (Y-m-d) számít.
 */
class DayScheduleResolver
{
    public function __construct(private WeekParityCalendar $parityCalendar) {}

    /**
     * @param  iterable<Staff>  $staff
     * @return array<int, array<string, StaffDaySchedule>> [staffId]['Y-m-d']
     */
    public function forStaff(iterable $staff, CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $staff = collect($staff);
        $rules = $this->load($staff->map(fn (Staff $member): int => $member->id)->all(), $firstDay, $lastDay);
        $schedules = [];

        foreach ($staff as $member) {
            foreach ($this->days($firstDay, $lastDay) as $date => $day) {
                $schedules[$member->id][$date] = $this->resolve($member, $day, $rules);
            }
        }

        return $schedules;
    }

    public function day(Staff $staff, CarbonImmutable $date): StaffDaySchedule
    {
        return $this->forStaff([$staff], $date, $date)[$staff->id][$date->toDateString()];
    }

    /**
     * A rendelő nyitvatartása naponként, munkatárs nélkül (ClinicHours, K4): heti minta, eltérés, zárás.
     *
     * @return array<string, list<Interval>> ['Y-m-d' => időszakok]
     */
    public function clinicOpening(CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $rules = $this->load([], $firstDay, $lastDay);
        $opening = [];

        foreach ($this->days($firstDay, $lastDay) as $date => $day) {
            $blocks = $rules['blocks']->filter(fn (ScheduleBlock $block): bool => $this->occursOn($block, $day));
            $opening[$date] = $this->intervals($day, $this->opening($day, $blocks, $rules['openingHours']));
        }

        return $opening;
    }

    /**
     * @param  array<int, int>  $staffIds
     * @return array{openingHours: Collection<int, OpeningHour>, shiftRules: Collection<int, ShiftRule>, blocks: Collection<int, ScheduleBlock>, settings: ClinicSettings}
     */
    private function load(array $staffIds, CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $first = $firstDay->toDateString();
        $last = $lastDay->toDateString();

        return [
            'openingHours' => OpeningHour::query()->get()->keyBy('weekday'),
            'shiftRules' => $staffIds === [] ? new Collection : ShiftRule::query()->whereIn('staff_id', $staffIds)->get(),
            'blocks' => ScheduleBlock::query()
                ->whereNotNull('published_at')
                ->where(fn (Builder $query) => $query->whereNull('staff_id')->orWhereIn('staff_id', $staffIds))
                ->where('starts_on', '<=', $last)
                ->where(fn (Builder $query) => $query->where('ends_on', '>=', $first)->orWhere(
                    fn (Builder $query) => $query->where('recurring', true)->where(
                        fn (Builder $query) => $query->whereNull('recurring_until')->orWhere('recurring_until', '>=', $first),
                    ),
                ))
                ->with(['targetCategory:id,name', 'targetService:id,name'])
                ->orderBy('start_time')
                ->orderBy('id')
                ->get(),
            'settings' => ClinicSettings::current(),
        ];
    }

    /**
     * @return array<string, CarbonImmutable> ['Y-m-d' => helyi éjfél]
     */
    private function days(CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $days = [];
        $day = CarbonImmutable::parse($firstDay->toDateString(), config('clinic.timezone'));

        while ($day->toDateString() <= $lastDay->toDateString()) {
            $days[$day->toDateString()] = $day;
            $day = $day->addDay();
        }

        return $days;
    }

    /**
     * @param  array{openingHours: Collection<int, OpeningHour>, shiftRules: Collection<int, ShiftRule>, blocks: Collection<int, ScheduleBlock>, settings: ClinicSettings}  $rules
     */
    private function resolve(Staff $staff, CarbonImmutable $day, array $rules): StaffDaySchedule
    {
        $blocks = $rules['blocks']->filter(
            fn (ScheduleBlock $block): bool => ($block->staff_id === null || $block->staff_id === $staff->id) && $this->occursOn($block, $day),
        );
        $ofKind = fn (ScheduleBlockKind $kind): Collection => $blocks->filter(fn (ScheduleBlock $block): bool => $block->kind === $kind);

        $opening = $this->opening($day, $blocks, $rules['openingHours']);
        $shift = $this->shift($staff, $day, $ofKind, $rules);

        $unavailable = [];
        foreach ([ScheduleBlockKind::Closure, ScheduleBlockKind::Leave, ScheduleBlockKind::Break] as $kind) {
            foreach ($ofKind($kind) as $block) {
                $unavailable[] = ['kind' => $kind, 'span' => $kind === ScheduleBlockKind::Break ? self::span($block) : [0, 1440]];
            }
        }

        $working = self::subtract(self::intersect($opening, $shift), array_column($unavailable, 'span'));

        $internalWindows = [];
        foreach ($ofKind(ScheduleBlockKind::InternalWindow) as $block) {
            foreach ($this->intervals($day, self::intersect([self::span($block)], $working)) as $interval) {
                $internalWindows[] = [
                    'interval' => $interval,
                    'targetCategoryId' => $block->target_category_id,
                    'targetServiceId' => $block->target_service_id,
                    'label' => $block->targetService->name ?? $block->targetCategory->name ?? '',
                ];
            }
        }

        $publicWindows = ! $staff->active || ! $staff->online_visible ? [] : self::subtract(
            self::intersect(self::union($ofKind(ScheduleBlockKind::OnlineWindow)->map(self::span(...))->all()), $working),
            $ofKind(ScheduleBlockKind::InternalWindow)->map(self::span(...))->all(),
        );

        return new StaffDaySchedule(
            staffId: $staff->id,
            date: $day,
            opening: $this->intervals($day, $opening),
            shift: $this->intervals($day, $shift),
            working: $this->intervals($day, $working),
            unavailable: array_map(fn (array $item): array => [
                'kind' => $item['kind'],
                'interval' => $this->intervals($day, [$item['span']])[0],
            ], $unavailable),
            internalWindows: $internalWindows,
            publicWindows: $this->intervals($day, $publicWindows),
        );
    }

    /**
     * Zárás napján üres; különben az eltérő nyitvatartás, ha van, egyébként a heti minta.
     *
     * @param  Collection<int, ScheduleBlock>  $blocks  az aznap érvényes bejegyzések
     * @param  Collection<int, OpeningHour>  $openingHours  kulcs: weekday
     * @return list<array{int, int}>
     */
    private function opening(CarbonImmutable $day, Collection $blocks, Collection $openingHours): array
    {
        if ($blocks->contains(fn (ScheduleBlock $block): bool => $block->kind === ScheduleBlockKind::Closure)) {
            return [];
        }

        $overrides = $blocks->filter(fn (ScheduleBlock $block): bool => $block->kind === ScheduleBlockKind::OpeningOverride);

        if ($overrides->isNotEmpty()) {
            return self::union($overrides->map(self::span(...))->all());
        }

        $weekly = $openingHours->get($day->dayOfWeekIso);

        return $weekly === null ? [] : [self::span($weekly)];
    }

    /**
     * Szabadság napján üres; különben az egyedi műszak, ha van („az adott dátum szabálya győz”), egyébként a heti szabályok.
     *
     * @param  callable(ScheduleBlockKind): Collection<int, ScheduleBlock>  $ofKind
     * @param  array{shiftRules: Collection<int, ShiftRule>, settings: ClinicSettings}  $rules
     * @return list<array{int, int}>
     */
    private function shift(Staff $staff, CarbonImmutable $day, callable $ofKind, array $rules): array
    {
        if ($ofKind(ScheduleBlockKind::Leave)->isNotEmpty()) {
            return [];
        }

        $overrides = $ofKind(ScheduleBlockKind::ShiftOverride);

        if ($overrides->isNotEmpty()) {
            return self::union($overrides->map(self::span(...))->all());
        }

        $parity = $this->parityCalendar->parityOf($day, $rules['settings']);

        return self::union($rules['shiftRules']
            ->filter(fn (ShiftRule $rule): bool => $rule->staff_id === $staff->id && $rule->appliesOn($day, $parity))
            ->map(self::span(...))
            ->all());
    }

    /** Ismétlődő bejegyzés hetente a starts_on napján, a recurring_until-ig; egyébként starts_on–ends_on. */
    private function occursOn(ScheduleBlock $block, CarbonImmutable $day): bool
    {
        $date = $day->toDateString();

        if ($date < $block->starts_on->toDateString()) {
            return false;
        }

        if (! $block->recurring) {
            return $date <= $block->ends_on->toDateString();
        }

        return $block->starts_on->dayOfWeekIso === $day->dayOfWeekIso
            && ($block->recurring_until === null || $date <= $block->recurring_until->toDateString());
    }

    /**
     * Helyi percekből budapesti időpontok; a falióra szerint, így az óraátállítás napján is.
     *
     * @param  list<array{int, int}>  $spans
     * @return list<Interval>
     */
    private function intervals(CarbonImmutable $day, array $spans): array
    {
        $at = fn (int $minutes): CarbonImmutable => $minutes === 1440 ? $day->addDay() : $day->setTime(intdiv($minutes, 60), $minutes % 60);

        return array_map(fn (array $span): Interval => new Interval($at($span[0]), $at($span[1])), $spans);
    }

    /**
     * @return array{int, int} helyi percek a "H:i:s" időmezőkből
     */
    private static function span(OpeningHour|ShiftRule|ScheduleBlock $rule): array
    {
        $minutes = fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);

        return [$minutes((string) $rule->start_time), $minutes((string) $rule->end_time)];
    }

    /**
     * Rendezi és egyesíti az átfedő vagy érintkező szakaszokat.
     *
     * @param  array<array{int, int}>  $spans
     * @return list<array{int, int}>
     */
    private static function union(array $spans): array
    {
        usort($spans, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $merged = [];

        foreach ($spans as [$start, $end]) {
            $last = array_key_last($merged);

            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /**
     * @param  list<array{int, int}>  $left
     * @param  list<array{int, int}>  $right
     * @return list<array{int, int}>
     */
    private static function intersect(array $left, array $right): array
    {
        $common = [];

        foreach ($left as [$a, $b]) {
            foreach ($right as [$c, $d]) {
                if (max($a, $c) < min($b, $d)) {
                    $common[] = [max($a, $c), min($b, $d)];
                }
            }
        }

        return self::union($common);
    }

    /**
     * @param  list<array{int, int}>  $spans
     * @param  array<array{int, int}>  $cuts
     * @return list<array{int, int}>
     */
    private static function subtract(array $spans, array $cuts): array
    {
        foreach ($cuts as [$cutStart, $cutEnd]) {
            $remaining = [];

            foreach ($spans as [$start, $end]) {
                if ($start < $cutStart) {
                    $remaining[] = [$start, min($end, $cutStart)];
                }

                if ($end > $cutEnd) {
                    $remaining[] = [max($start, $cutEnd), $end];
                }
            }

            $spans = $remaining;
        }

        return $spans;
    }
}
