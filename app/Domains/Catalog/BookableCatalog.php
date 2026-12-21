<?php

namespace App\Domains\Catalog;

use App\Domains\Staff\Staff;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\ValidationException;

/**
 * A katalógus egyetlen olvasási szabálya: mi foglalható, kinél, melyik csatornán.
 *
 * Foglalható a szolgáltatás, ha nem archivált, minden őskategóriája aktív, és van legalább egy jogosult (service_staff),
 * aktív munkatársa. Nyilvános csatornán ezen felül nyilvános láthatóságú, és a munkatárs online is látható.
 * Minden foglalási írás az assertBookable-t hívja (ATVETEL 03–04).
 */
class BookableCatalog
{
    /**
     * A gazdinak látható fa (kategória › almenü › szolgáltatás), szülőnként a közös sort_order szerint, üres ág nélkül.
     * Munkatárssal csak az általa végezhető nyilvános szolgáltatások ágai („Munkatárs szerint” út).
     *
     * @return list<array<string, mixed>>
     */
    public function publicTree(?Staff $staff = null): array
    {
        $categories = Category::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $services = $this->query($categories, Channel::Public, $staff)->get()->groupBy('category_id');

        return $this->branch(null, $categories->groupBy(fn (Category $category): int => $category->parent_id ?? 0), $services);
    }

    /**
     * A csatornán foglalható szolgáltatások; munkatárssal csak az általa végezhetők. A staff kapcsolat csak az alkalmasakat tartalmazza.
     *
     * @return Collection<int, Service>
     */
    public function bookableServices(Channel $channel, ?Staff $staff = null): Collection
    {
        return $this->query(Category::query()->get(), $channel, $staff)->get();
    }

    /**
     * A munkatárs által a személyzeti csatornán foglalható szolgáltatások a katalógusfa sorrendjében, ahogy az
     * Admin › Szolgáltatások és a gazdi is látja (kategória › almenü › szolgáltatás, szülőnként a közös sort_order).
     *
     * @return Collection<int, Service>
     */
    public function staffServicesInCatalogOrder(Staff $staff): Collection
    {
        $categories = Category::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $services = $this->query($categories, Channel::Staff, $staff)->get();
        $tree = $this->branch(null, $categories->groupBy(fn (Category $category): int => $category->parent_id ?? 0), $services->groupBy('category_id'));
        $position = array_flip($this->serviceIds($tree));

        return $services->sortBy(fn (Service $service): int => $position[$service->id] ?? PHP_INT_MAX)->values();
    }

    /**
     * A szolgáltatásra a csatornán alkalmas munkatársak azonosító szerint; nem foglalható szolgáltatásnál üres.
     *
     * @return Collection<int, Staff>
     */
    public function eligibleStaff(Service $service, Channel $channel): Collection
    {
        return $this->query(Category::query()->get(), $channel)->whereKey($service->id)->first()->staff ?? new Collection;
    }

    /**
     * @throws ValidationException ha a szolgáltatás nem foglalható, vagy a munkatárs nem végezheti
     */
    public function assertBookable(Service $service, Staff $staff, Channel $channel): void
    {
        $eligibleStaff = $this->eligibleStaff($service, $channel);

        if ($eligibleStaff->isEmpty()) {
            throw ValidationException::withMessages(['service_id' => 'Ez a vizittípus most nem foglalható.']);
        }

        if (! $eligibleStaff->contains($staff)) {
            throw ValidationException::withMessages(['staff_id' => 'A kiválasztott munkatárs ezt a vizitet nem végzi.']);
        }
    }

    /**
     * @param  Collection<int, Category>  $categories  az összes kategória
     * @return Builder<Service>
     */
    private function query(Collection $categories, Channel $channel, ?Staff $staff = null): Builder
    {
        return Service::query()
            ->whereNull('archived_at')
            ->whereIn('category_id', $this->activeCategoryIds($categories))
            ->when($channel === Channel::Public, fn (Builder $query) => $query->where('visibility', ServiceVisibility::Public))
            ->whereHas('staff', function (Builder $query) use ($channel, $staff): void {
                $this->eligible($query, $channel);
                $query->when($staff !== null, fn (Builder $query) => $query->whereKey($staff?->id));
            })
            ->with(['staff' => function (QueryBuilder $query) use ($channel): void {
                $this->eligible($query, $channel);
                $query->orderBy('staff.id');
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * Az alkalmas munkatárs feltétele a staff táblán: aktív, nyilvános csatornán online is látható.
     */
    private function eligible(QueryBuilder $query, Channel $channel): void
    {
        $query->where('staff.active', true);

        if ($channel === Channel::Public) {
            $query->where('staff.online_visible', true);
        }
    }

    /**
     * Azok a kategóriák, amelyeknek ők maguk és minden ősük aktív.
     *
     * @param  Collection<int, Category>  $categories
     * @return array<int, int|string>
     */
    private function activeCategoryIds(Collection $categories): array
    {
        $byId = $categories->keyBy('id');

        return $categories->filter(function (Category $category) use ($byId): bool {
            // A lépésszám-korlát csak sérült (körkörös) adat ellen véd; a modell nem enged kört.
            for ($steps = 0; $category !== null && $steps <= $byId->count(); $steps++) {
                if (! $category->active) {
                    return false;
                }

                $category = $category->parent_id === null ? null : $byId->get($category->parent_id);
            }

            return $category === null;
        })->modelKeys();
    }

    /**
     * A fa szolgáltatásai mélységi bejárással, a megjelenítés sorrendjében.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<int>
     */
    private function serviceIds(array $nodes): array
    {
        return array_merge(...array_map(
            fn (array $node): array => $node['kind'] === 'service' ? [$node['id']] : $this->serviceIds($node['children']),
            $nodes,
        ));
    }

    /**
     * A szülő alatti kategóriák és szolgáltatások a közös sort_order szerint; az üres ág kimarad.
     *
     * @param  SupportCollection<int, Collection<int, Category>>  $categoriesByParent  kulcs: parent_id, a gyökérnél 0
     * @param  SupportCollection<int, Collection<int, Service>>  $servicesByCategory
     * @return list<array<string, mixed>>
     */
    private function branch(?int $parentId, SupportCollection $categoriesByParent, SupportCollection $servicesByCategory): array
    {
        $categories = collect($categoriesByParent->get($parentId ?? 0, []))
            ->map(fn (Category $category): array => ['sort' => $category->sort_order, 'node' => [
                'kind' => 'category',
                'id' => $category->id,
                'name' => $category->name,
                'children' => $this->branch($category->id, $categoriesByParent, $servicesByCategory),
            ]])
            ->reject(fn (array $item): bool => $item['node']['children'] === []);

        $services = collect($parentId === null ? [] : $servicesByCategory->get($parentId, []))
            ->map(fn (Service $service): array => ['sort' => $service->sort_order, 'node' => [
                'kind' => 'service',
                'id' => $service->id,
                'name' => $service->name,
                'durationMin' => $service->duration_min,
                'approvalMode' => $service->approval_mode,
                'staffIds' => $service->staff->modelKeys(),
            ]]);

        // A stabil rendezés azonos sort_order mellett a kategóriát hagyja elöl, mindkettőt név szerint.
        return array_values($categories->concat($services)->sortBy('sort')->map(fn (array $item): array => $item['node'])->all());
    }
}
