<?php

namespace App\Domains\Catalog;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Schedule\ScheduleConflictException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A szolgáltatásmenü sorrendje és a kezelés szabályai (Admin › Szolgáltatások, KOVETELMENYEK 3.).
 * Egy szülőn belül a kategóriák és a szolgáltatások közös sort_order sorrendet alkotnak.
 */
class ServiceMenu
{
    public const STAFF_REMOVAL_REASON = 'A munkatárs nem végezheti ezt a vizitet.';

    /**
     * Közös sorrend: sort_order, azonos értéknél a kategória előbb, majd az azonosító.
     *
     * @param  Collection<int, Category|Service>  $nodes
     * @return Collection<int, Category|Service>
     */
    public static function ordered(Collection $nodes): Collection
    {
        return $nodes->sortBy([
            ['sort_order', 'asc'],
            fn (Category|Service $a, Category|Service $b): int => ($a instanceof Service) <=> ($b instanceof Service),
            ['id', 'asc'],
        ])->values();
    }

    /**
     * A szülő közvetlen elemei sorrendben (null: a főkategóriák).
     *
     * @return Collection<int, Category|Service>
     */
    public function siblings(?int $parentId): Collection
    {
        /** @var Collection<int, Category|Service> $nodes */
        $nodes = Category::where('parent_id', $parentId)->get()->toBase()
            ->concat($parentId === null ? [] : Service::where('category_id', $parentId)->get());

        return self::ordered($nodes);
    }

    /**
     * A szülő végére kerülő elem sort_order értéke.
     */
    public function nextSortOrder(?int $parentId): int
    {
        return (int) max(
            Category::where('parent_id', $parentId)->max('sort_order'),
            $parentId === null ? 0 : Service::where('category_id', $parentId)->max('sort_order'),
        ) + 1;
    }

    /**
     * Egy hellyel feljebb (-1) vagy lejjebb (+1) a testvérei között; a testvérlista 1-től újraszámozódik. A szélső elem nem mozdul.
     */
    public function move(Category|Service $node, int $delta): void
    {
        DB::transaction(function () use ($node, $delta): void {
            $siblings = $this->siblings($node instanceof Service ? $node->category_id : $node->parent_id);
            $index = $siblings->search(fn (Category|Service $sibling): bool => $sibling::class === $node::class && $sibling->id === $node->id);

            if ($index === false || $index + $delta < 0 || $index + $delta >= $siblings->count()) {
                return;
            }

            $siblings = $siblings->all();
            [$siblings[$index], $siblings[$index + $delta]] = [$siblings[$index + $delta], $siblings[$index]];

            foreach ($siblings as $position => $sibling) {
                $sibling->update(['sort_order' => $position + 1]);
            }
        });
    }

    /**
     * A kategória és minden leszármazottjának azonosítója.
     *
     * @return array<int, int>
     */
    public function categoryWithDescendants(Category $category): array
    {
        $ids = $frontier = [$category->id];

        while ($frontier !== []) {
            $frontier = Category::whereIn('parent_id', $frontier)->pluck('id')->map(intval(...))->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    /**
     * Jövőbeli függő vagy visszaigazolt vizitek: az archiválás után is érvényesek maradnak (spec, K1).
     *
     * @param  array<int, int>  $serviceIds
     * @return Builder<Appointment>
     */
    public function liveAppointments(array $serviceIds): Builder
    {
        return Appointment::whereIn('service_id', $serviceIds)
            ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed])
            ->where('ends_at', '>', now()->toIso8601String());
    }

    /**
     * A kivett munkatársak jövőbeli vizitjei ebből a szolgáltatásból; ha van, a kivétel elmarad (spec, K2).
     * A lista nem tartalmaz gazdi- és kisállatadatot.
     *
     * @param  array<int, int>  $removedStaffIds
     * @return array<int, array{appointmentId: int, publicId: string, staffId: int, startsAt: string, endsAt: string, serviceName: string, status: AppointmentStatus, reason: string}>
     */
    public function staffRemovalConflicts(Service $service, array $removedStaffIds): array
    {
        if ($removedStaffIds === []) {
            return [];
        }

        return $this->liveAppointments([$service->id])
            ->whereIn('staff_id', $removedStaffIds)
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Appointment $appointment): array => ScheduleConflictException::row($appointment, self::STAFF_REMOVAL_REASON))
            ->values()
            ->all();
    }
}
