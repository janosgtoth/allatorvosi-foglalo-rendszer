<?php

namespace App\Domains\Availability;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceVisibility;
use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\Interval;
use App\Domains\Schedule\Placement;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;

/**
 * A szabad kezdések egyetlen számítása (MUSZAKI-TERV 3.1–3.6): ugyanez dönt kereséskor és az írási tranzakcióban.
 * Sávok (DayScheduleResolver) − foglalt idő (pending, confirmed, completed vizitek) a rácson (SlotGrid), a csatorna
 * időszabályaival (BookingRules). Az eltérő szabályú sávok külön hívásban számolnak, így nem egyesülnek. Nincs gyorsítótár.
 *
 * A bemeneti dátumoknak csak a naptári napja (Y-m-d) számít, a kimenet budapesti idő.
 */
class SlotFinder
{
    /** Az egyéni hosszú kézi foglalás (08, a napi nézet naptára) kezdési lépése, a foglalási rácstól függetlenül. */
    private const CUSTOM_STEP_MINUTES = 5;

    public function __construct(
        private BookingRules $rules,
        private BookableCatalog $catalog,
        private DayScheduleResolver $resolver,
        private Placement $placement,
    ) {}

    /**
     * A gazdi kínálata egy helyi napra; $staff = null: „Bárki”.
     *
     * @return list<Slot> kezdés, majd staffId szerint; nem foglalható szolgáltatásnál []
     */
    public function publicStarts(Service $service, ?Staff $staff, CarbonImmutable $localDate): array
    {
        $date = $this->localDay($localDate);

        return $this->publicSlots($service, $staff, $date, $date)[$date->toDateString()] ?? [];
    }

    /** Az $afterLocalDate utáni első nap a horizon végéig, amelyen van nyilvános kezdés. */
    public function nextPublicDate(Service $service, ?Staff $staff, CarbonImmutable $afterLocalDate): ?CarbonImmutable
    {
        $date = array_key_first($this->publicSlots($service, $staff, $this->localDay($afterLocalDate)->addDay(), $this->publicHorizon()['last']));

        return $date === null ? null : CarbonImmutable::parse($date, config('clinic.timezone'));
    }

    /**
     * Munkatársanként az első nyilvános kezdés a horizonon belül; az azonos kezdés holtverseny, mind választható.
     *
     * @return list<Slot> kezdés, majd staffId szerint
     */
    public function earliestPublic(Service $service): array
    {
        $horizon = $this->publicHorizon();
        $first = [];

        foreach ($this->publicSlots($service, null, $horizon['first'], $horizon['last']) as $slots) {
            foreach ($slots as $slot) {
                $first[$slot->staffId] ??= $slot;
            }
        }

        return self::sorted(array_values($first));
    }

    /**
     * @return array{first: CarbonImmutable, last: CarbonImmutable}
     */
    public function publicHorizon(): array
    {
        return $this->rules->publicHorizon(now());
    }

    /**
     * A személyzeti kínálat egy munkatársra; $ignore (átfoglalás): a saját régi vizit nem foglalt, a pillanatkép-hossza számít.
     * $durationMin: egyéni hossz 5 perces kezdésekkel (08).
     *
     * @return list<Slot>
     */
    public function staffStarts(Service $service, Staff $staff, CarbonImmutable $localDate, ?Appointment $ignore = null, ?int $durationMin = null): array
    {
        return $this->staffOptions($staff, $localDate, [$service], $ignore, $durationMin)[$service->id];
    }

    /**
     * Több szolgáltatás személyzeti kínálata egy feloldással (a napi nézet bookingOptions propja).
     *
     * @param  iterable<Service>  $services
     * @return array<int, list<Slot>> [serviceId => kezdések]
     */
    public function staffDayOptions(Staff $staff, CarbonImmutable $localDate, iterable $services): array
    {
        return $this->staffOptions($staff, $localDate, $services, null);
    }

    /**
     * A személyzeti kínálat első $limit kezdése a mai naptól $days napig (09, az új időpont ablak): napról napra a staffStarts.
     * shortcut: naponként külön feloldás és lekérdezés (üres eredménynél $days + 1 kör); lassú válasznál egy tartományra kell kiterjeszteni.
     *
     * @return list<Slot> kezdés szerint
     */
    public function earliestStaff(Service $service, Staff $staff, int $limit, int $days): array
    {
        if (! $this->catalog->bookableServices(Channel::Staff, $staff)->contains($service)) {
            return [];
        }

        $today = CarbonImmutable::now(config('clinic.timezone'))->startOfDay();
        $found = [];

        for ($offset = 0; $offset <= $days && count($found) < $limit; $offset++) {
            $found = [...$found, ...$this->staffStarts($service, $staff, $today->addDays($offset))];
        }

        return array_slice($found, 0, $limit);
    }

    /**
     * @throws SlotUnavailable ha a kezdés nincs a csatorna aznapi kínálatában
     */
    public function assertAvailable(Service $service, Staff $staff, CarbonImmutable $start, Channel $channel, ?Appointment $ignore = null, ?int $durationMin = null): void
    {
        $date = $this->localDay($start->setTimezone(config('clinic.timezone')));
        // Egyéni hossz csak a személyzeti csatornán van; a gazdi mindig a szolgáltatás hosszát foglalja.
        $slots = $channel === Channel::Public
            ? $this->publicStarts($service, $staff, $date)
            : $this->staffStarts($service, $staff, $date, $ignore, $durationMin);

        foreach ($slots as $slot) {
            if ($slot->staffId === $staff->id && $slot->startsAt->equalTo($start)) {
                return;
            }
        }

        throw SlotUnavailable::notOffered();
    }

    /**
     * A nyilvános kezdések a [first, last] napokon, a horizonra vágva. A beosztás a mai naptól oldódik fel, mert a kézi
     * határidő (K4) a megelőző napok nyitvatartását is nézi.
     *
     * @return array<string, list<Slot>> ['Y-m-d' => kezdések], csak a kezdéssel bíró napok, dátum szerint
     */
    private function publicSlots(Service $service, ?Staff $staff, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $now = now();
        $horizon = $this->rules->publicHorizon($now);
        $first = $first->max($horizon['first']);
        $last = $last->min($horizon['last']);
        $members = $this->catalog->eligibleStaff($service, Channel::Public)
            ->when($staff !== null, fn ($members) => $members->where('id', $staff?->id));

        if ($members->isEmpty() || $first->greaterThan($last)) {
            return [];
        }

        $days = $this->resolver->forStaff($members, $horizon['first'], $last);
        $busy = $this->busy($members->modelKeys(), $first, $last, null);
        $openingDays = reset($days);
        $isClinicOpenDay = fn (CarbonImmutable $day): bool => isset($openingDays[$day->toDateString()]) && $openingDays[$day->toDateString()]->opening !== [];
        $step = $this->rules->stepFor($service->duration_min);
        $slots = [];

        foreach ($days as $staffId => $byDate) {
            foreach ($byDate as $date => $day) {
                if ($date < $first->toDateString()) {
                    continue;
                }

                foreach (SlotGrid::starts($day->publicWindows, $busy[$staffId] ?? [], $service->duration_min, $step) as $start) {
                    if ($this->rules->acceptsPublicStart($start, $service->approval_mode, $now, $isClinicOpenDay)) {
                        $slots[$date][] = new Slot($staffId, $start, $start->addMinutes($service->duration_min), $service->duration_min);
                    }
                }
            }
        }

        ksort($slots);

        return array_map(self::sorted(...), $slots);
    }

    /**
     * Személyzeti csatorna (02 K3): a belső szolgáltatás csak az engedő célú belső sávba; a nyilvános az általános
     * munkaidőbe (a belső sávok nélkül) és külön hívásban az engedő célú belső sávokba.
     *
     * @param  iterable<Service>  $services
     * @return array<int, list<Slot>>
     */
    private function staffOptions(Staff $staff, CarbonImmutable $localDate, iterable $services, ?Appointment $ignore, ?int $durationMin = null): array
    {
        $date = $this->localDay($localDate);
        $day = $this->resolver->day($staff, $date);
        $busy = $this->busy([$staff->id], $date, $date, $ignore)[$staff->id] ?? [];
        $bookable = $this->catalog->bookableServices(Channel::Staff, $staff)->modelKeys();
        // Átfoglalásnál ugyanannál a munkatársnál az archivált szolgáltatás nem akadály (02 K1).
        $keepsOwnStaff = $ignore !== null && $ignore->staff_id === $staff->id;
        $internal = array_column($day->internalWindows, 'interval');
        $categoryParents = $this->placement->categoryParents();
        $now = now();
        $options = [];

        foreach ($services as $service) {
            $options[$service->id] = [];

            if (! $staff->active || (! $keepsOwnStaff && ! in_array($service->id, $bookable, true))) {
                continue;
            }

            $duration = $durationMin ?? $ignore->duration_min ?? $service->duration_min;
            $step = $durationMin !== null ? self::CUSTOM_STEP_MINUTES : $this->rules->stepFor($duration);
            $starts = $service->visibility === ServiceVisibility::Public
                ? SlotGrid::starts($day->working, [...$busy, ...$internal], $duration, $step)
                : [];

            foreach ($day->internalWindows as $window) {
                if ($this->placement->allows($window, $service, $categoryParents)) {
                    $starts = [...$starts, ...SlotGrid::starts([$window['interval']], $busy, $duration, $step)];
                }
            }

            foreach ($starts as $start) {
                if ($this->rules->acceptsStaffStart($start, $now)) {
                    $options[$service->id][] = new Slot($staff->id, $start, $start->addMinutes($duration), $duration);
                }
            }

            $options[$service->id] = self::sorted($options[$service->id]);
        }

        return $options;
    }

    /**
     * A munkatársak foglalt ideje a napokon, egy lekérdezéssel; ugyanazok az állapotok, mint a no_staff_overlap kényszerben.
     *
     * @param  array<int, int>  $staffIds
     * @return array<int, list<Interval>> [staffId => foglalt időszakok]
     */
    private function busy(array $staffIds, CarbonImmutable $first, CarbonImmutable $last, ?Appointment $ignore): array
    {
        return Appointment::query()
            ->whereIn('staff_id', $staffIds)
            ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::Completed])
            ->where('starts_at', '<', $last->addDay()->toIso8601String())
            ->where('ends_at', '>', $first->toIso8601String())
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore?->id))
            ->get(['staff_id', 'starts_at', 'ends_at'])
            ->groupBy('staff_id')
            ->map(fn ($appointments): array => array_values($appointments
                ->map(fn (Appointment $appointment): Interval => new Interval($appointment->starts_at, $appointment->ends_at))
                ->all()))
            ->all();
    }

    private function localDay(CarbonImmutable $moment): CarbonImmutable
    {
        return CarbonImmutable::parse($moment->toDateString(), config('clinic.timezone'));
    }

    /**
     * @param  list<Slot>  $slots
     * @return list<Slot> kezdés, majd staffId szerint
     */
    private static function sorted(array $slots): array
    {
        usort($slots, fn (Slot $a, Slot $b): int => [$a->startsAt->getTimestamp(), $a->staffId] <=> [$b->startsAt->getTimestamp(), $b->staffId]);

        return $slots;
    }
}
