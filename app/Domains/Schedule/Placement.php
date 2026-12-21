<?php

namespace App\Domains\Schedule;

use App\Domains\Appointments\Appointment;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Elhelyezhető-e egy (meglévő) vizit a beosztásban, személyzeti csatornán: a munkatárs aktív és jogosult, a vizit teljes
 * hosszában munkaidőben van, és belső sávot csak akkor fed, ha teljesen azon belül van, és a sáv célja engedi.
 * Az online sávon kívüli munkaidő megfelel. Az archiválás és a láthatóság nem számít (K1).
 */
class Placement
{
    public function __construct(private DayScheduleResolver $resolver) {}

    /** null: elhelyezhető; különben az első nem teljesülő ok magyarul. */
    public function check(Staff $staff, Service $service, CarbonImmutable $start, CarbonImmutable $end): ?string
    {
        return $this->reason(
            $staff,
            $service,
            $start,
            $end,
            $this->resolver->day($staff, $start->setTimezone(config('clinic.timezone'))),
            $service->staff()->whereKey($staff->id)->exists(),
            $this->categoryParents(),
        );
    }

    /**
     * Sok vizit egyszerre, ugyanazzal a szabállyal: a beosztást, a jogosultságot és a kategóriafát egyszer tölti be.
     *
     * @param  Collection<int, Appointment>  $appointments
     * @return array<int, string> [appointmentId => az első nem teljesülő ok]; az elhelyezhető vizit nem szerepel
     */
    public function checkAppointments(Collection $appointments): array
    {
        if ($appointments->isEmpty()) {
            return [];
        }

        $appointments->loadMissing(['staff', 'service']);
        $timezone = config('clinic.timezone');
        $localStarts = $appointments->map(fn (Appointment $appointment): CarbonImmutable => $appointment->starts_at->setTimezone($timezone));
        $days = $this->resolver->forStaff($appointments->pluck('staff')->unique('id'), $localStarts->min(), $localStarts->max());
        $eligible = DB::table('service_staff')
            ->whereIn('service_id', $appointments->pluck('service_id')->unique())
            ->get()
            ->mapWithKeys(fn (object $row): array => ["{$row->service_id}:{$row->staff_id}" => true]);
        $parents = $this->categoryParents();
        $reasons = [];

        foreach ($appointments as $appointment) {
            $reason = $this->reason(
                $appointment->staff,
                $appointment->service,
                $appointment->starts_at,
                $appointment->ends_at,
                $days[$appointment->staff_id][$appointment->starts_at->setTimezone($timezone)->toDateString()],
                $eligible->has("{$appointment->service_id}:{$appointment->staff_id}"),
                $parents,
            );

            if ($reason !== null) {
                $reasons[$appointment->id] = $reason;
            }
        }

        return $reasons;
    }

    /**
     * @param  array<int, int|null>  $categoryParents  [categoryId => parentId]
     */
    private function reason(Staff $staff, Service $service, CarbonImmutable $start, CarbonImmutable $end, StaffDaySchedule $day, bool $eligible, array $categoryParents): ?string
    {
        if (! $staff->active) {
            return 'A munkatárs profilja inaktív.';
        }

        if (! $eligible) {
            return 'A munkatárs nem végezheti ezt a vizitet.';
        }

        foreach ($day->unavailable as $item) {
            if ($item['interval']->overlaps($start, $end)) {
                return match ($item['kind']) {
                    ScheduleBlockKind::Closure => 'Zárás fedi.',
                    ScheduleBlockKind::Leave => 'Szabadság fedi.',
                    default => 'Szünet fedi.',
                };
            }
        }

        $covered = fn (array $intervals): bool => collect($intervals)->contains(fn (Interval $interval): bool => $interval->covers($start, $end));

        if (! $covered($day->opening)) {
            return 'A rendelő ekkor zárva.';
        }

        if (! $covered($day->shift)) {
            return 'A munkatárs ekkor nem dolgozik.';
        }

        foreach ($day->internalWindows as $window) {
            if ($window['interval']->overlaps($start, $end)
                && ! ($window['interval']->covers($start, $end) && $this->allows($window, $service, $categoryParents))) {
                return 'Belső speciális sáv fedi.';
            }
        }

        return null;
    }

    /**
     * A sáv célja a szolgáltatás, vagy annak kategóriája, illetve bármely őskategóriája.
     *
     * @param  array{targetCategoryId: ?int, targetServiceId: ?int}  $window
     * @param  array<int, int|null>  $categoryParents
     */
    public function allows(array $window, Service $service, array $categoryParents): bool
    {
        if ($window['targetServiceId'] !== null) {
            return $window['targetServiceId'] === $service->id;
        }

        // A lépésszám-korlát csak sérült (körkörös) adat ellen véd; a modell nem enged kört.
        for ($categoryId = $service->category_id, $steps = 0; $categoryId !== null && $steps < 100; $steps++) {
            if ($categoryId === $window['targetCategoryId']) {
                return true;
            }

            $categoryId = $categoryParents[$categoryId] ?? null;
        }

        return false;
    }

    /**
     * @return array<int, int|null> [categoryId => parentId]
     */
    public function categoryParents(): array
    {
        return Category::query()->pluck('parent_id', 'id')->all();
    }
}
