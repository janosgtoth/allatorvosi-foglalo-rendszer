<?php

namespace App\Http\Controllers\Booking;

use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A gazdi három keresési útjának katalóguslépései (Gazdi/Choose). Minden elem a BookableCatalog nyilvános fájából jön;
 * az ismeretlen, archivált, nem nyilvános, letiltott ágban lévő vagy nem online látható elemre 404, okmegjelölés nélkül.
 */
class BookingCatalogController extends Controller
{
    public function __construct(private BookableCatalog $catalog) {}

    /**
     * Vizit típusa szerint: kategória nélkül a gyökér, kategóriával annak gyerekei.
     */
    public function byService(Request $request): Response
    {
        $tree = $this->catalog->publicTree();
        $trail = [];
        $nodes = $tree;

        if ($request->has('kategoria')) {
            $found = $this->find($tree, 'category', $this->queryId($request, 'kategoria'));
            abort_if($found === null, 404);
            $trail = [...$found['trail'], $found['node']];
            $nodes = $found['node']['children'];
        }

        $parent = $trail[count($trail) - 2] ?? null;

        return Inertia::render('Gazdi/Choose', [
            'picks' => $trail === [] ? [] : [
                ['label' => 'Kategória', 'value' => implode(' › ', array_column($trail, 'name'))],
            ],
            'groups' => [[
                'heading' => null,
                'options' => array_map(fn (array $node): array => $node['kind'] === 'category'
                    ? [
                        'kind' => 'category',
                        'id' => $node['id'],
                        'name' => $node['name'],
                        'serviceNames' => array_column($this->services([$node]), 'name'),
                        'href' => route('booking.by-service', ['kategoria' => $node['id']]),
                    ]
                    : $this->serviceOption($node, route('booking.by-service.staff', ['szolgaltatas' => $node['id']])), $nodes),
            ]],
            'backHref' => match (true) {
                $trail === [] => route('home'),
                $parent === null => route('booking.by-service'),
                default => route('booking.by-service', ['kategoria' => $parent['id']]),
            },
        ]);
    }

    /**
     * A szolgáltatás nyilvános munkatársai és a „Bárki” lehetőség.
     */
    public function byServiceStaff(Request $request): Response
    {
        $found = $this->find($this->catalog->publicTree(), 'service', $this->queryId($request, 'szolgaltatas'));
        abort_if($found === null, 404);
        $service = $found['node'];

        $staff = $this->catalog->eligibleStaff(Service::query()->whereKey($service['id'])->firstOrFail(), Channel::Public);

        return Inertia::render('Gazdi/Choose', [
            'picks' => [$this->visitLine($service)],
            'groups' => [[
                'heading' => null,
                'options' => [
                    ...$staff->map(fn (Staff $member): array => [
                        'kind' => 'staff',
                        'id' => $member->id,
                        'name' => $member->display_name,
                        'serviceNames' => [],
                        'href' => route('booking.slots', ['szolgaltatas' => $service['id'], 'munkatars' => $member->id]),
                    ]),
                    ['kind' => 'anyone', 'href' => route('booking.slots', ['szolgaltatas' => $service['id'], 'munkatars' => 'barki'])],
                ],
            ]],
            'backHref' => route('booking.by-service', ['kategoria' => $found['trail'][count($found['trail']) - 1]['id']]),
        ]);
    }

    /**
     * Munkatárs szerint: az online látható munkatársak, akiknek van nyilvánosan foglalható szolgáltatásuk.
     */
    public function byStaff(): Response
    {
        $services = $this->services($this->catalog->publicTree());
        $staffIds = array_unique(array_merge(...array_column($services, 'staffIds')));

        return Inertia::render('Gazdi/Choose', [
            'picks' => [],
            'groups' => [[
                'heading' => null,
                'options' => Staff::query()->whereKey($staffIds)->orderBy('id')->get()->map(fn (Staff $member): array => [
                    'kind' => 'staff',
                    'id' => $member->id,
                    'name' => $member->display_name,
                    'serviceNames' => array_column(
                        array_filter($services, fn (array $service): bool => in_array($member->id, $service['staffIds'], true)),
                        'name',
                    ),
                    'href' => route('booking.by-staff.services', ['munkatars' => $member->id]),
                ]),
            ]],
            'backHref' => route('home'),
        ]);
    }

    /**
     * A munkatárs nyilvános szolgáltatásai, felső kategóriánként.
     */
    public function byStaffServices(Request $request): Response
    {
        $staff = Staff::query()->where('active', true)->where('online_visible', true)->find($this->queryId($request, 'munkatars'));
        abort_if($staff === null, 404);

        return Inertia::render('Gazdi/Choose', [
            'picks' => [['label' => 'Munkatárs', 'value' => $staff->display_name]],
            'groups' => $this->groupedServices(
                $this->catalog->publicTree($staff),
                fn (array $service): string => route('booking.slots', ['szolgaltatas' => $service['id'], 'munkatars' => $staff->id]),
            ),
            'backHref' => route('booking.by-staff'),
        ]);
    }

    /**
     * Legkorábbi időpont (felhasználói döntés, 2026-12-16): a nyilvános szolgáltatások időtartam szerinti sávokban
     * („5 perces” … „1 órás”, a szolgáltatások hosszából), mindegyik a legkorábbi szabad kezdésével; sávon belül a
     * korábbi kezdés elöl. A választás a munkatársankénti első kezdésekhez visz.
     */
    public function earliest(SlotFinder $finder): Response
    {
        // Szolgáltatásonként egy teljes horizontos keresés (~0,1 s): a nyilvános oldalon egy percig gyorsítótárból jön.
        // A tájékoztató kezdés így legfeljebb egy percet késhet; a választás utáni találat élőben számol.
        $earliest = Cache::remember('booking.earliest-starts', 60, fn (): array => $this->catalog->bookableServices(Channel::Public)
            ->mapWithKeys(fn (Service $service): array => [$service->id => ($finder->earliestPublic($service)[0] ?? null)?->toArray()['startsAt']])
            ->all());
        $options = collect($this->services($this->catalog->publicTree()))
            ->map(fn (array $service): array => [
                ...$this->serviceOption($service, route('booking.earliest.result', ['szolgaltatas' => $service['id']])),
                'earliestAt' => $earliest[$service['id']] ?? null,
            ]);

        return Inertia::render('Gazdi/Choose', [
            'picks' => [],
            'groups' => $options->groupBy('durationMin')->sortKeys()
                ->map(fn ($band, int $minutes): array => [
                    'heading' => self::durationHeading($minutes),
                    // Szabad kezdés nélkül a sáv végére; egyébként a katalógus sorrendje marad (stabil rendezés).
                    'options' => $band->sortBy(fn (array $option): string => $option['earliestAt'] === null ? '~' : CarbonImmutable::parse($option['earliestAt'])->utc()->toIso8601String())->values()->all(),
                ])->values()->all(),
            'backHref' => route('home'),
            'earliest' => true,
        ]);
    }

    /** „5 perces”, „1 órás”, „1 óra 30 perces”. */
    private static function durationHeading(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$rest} perces",
            $rest === 0 => "{$hours} órás",
            default => "{$hours} óra {$rest} perces",
        };
    }

    /**
     * Egész azonosító a lekérdezésből; hiányzó vagy hibás értékre 404.
     */
    private function queryId(Request $request, string $key): int
    {
        $id = filter_var($request->query($key), FILTER_VALIDATE_INT);
        abort_if($id === false, 404);

        return $id;
    }

    /**
     * Egy csomópont a fában, az őskategóriák sorával.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array<string, mixed>>  $trail
     * @return array{node: array<string, mixed>, trail: list<array<string, mixed>>}|null
     */
    private function find(array $nodes, string $kind, int $id, array $trail = []): ?array
    {
        foreach ($nodes as $node) {
            if ($node['kind'] === $kind && $node['id'] === $id) {
                return ['node' => $node, 'trail' => $trail];
            }

            if ($node['kind'] === 'category' && ($found = $this->find($node['children'], $kind, $id, [...$trail, $node])) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Az ág összes szolgáltatása a fa sorrendjében.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private function services(array $nodes): array
    {
        return array_merge(...array_map(
            fn (array $node): array => $node['kind'] === 'service' ? [$node] : $this->services($node['children']),
            $nodes,
        ));
    }

    /**
     * Felső kategóriánként egy csoport, benne az ág szolgáltatásai a fa sorrendjében.
     *
     * @param  list<array<string, mixed>>  $tree
     * @param  callable(array<string, mixed>): string  $href
     * @return list<array{heading: string, options: list<array<string, mixed>>}>
     */
    private function groupedServices(array $tree, callable $href): array
    {
        return array_map(fn (array $category): array => [
            'heading' => $category['name'],
            'options' => array_map(fn (array $service): array => $this->serviceOption($service, $href($service)), $this->services([$category])),
        ], $tree);
    }

    /**
     * @param  array<string, mixed>  $service
     * @return array<string, mixed>
     */
    private function serviceOption(array $service, string $href): array
    {
        return [
            'kind' => 'service',
            'id' => $service['id'],
            'name' => $service['name'],
            'durationMin' => $service['durationMin'],
            'approvalMode' => $service['approvalMode'],
            'href' => $href,
        ];
    }

    /**
     * @param  array<string, mixed>  $service
     * @return array{label: string, value: string}
     */
    public static function visitLine(array $service): array
    {
        $hours = intdiv($service['durationMin'], 60);
        $minutes = $service['durationMin'] % 60;
        // A kliens formatDuration-jével azonos alak.
        $duration = match (true) {
            $hours === 0 => "{$minutes} perc",
            $minutes === 0 => "{$hours} óra",
            default => "{$hours} óra {$minutes} perc",
        };

        return ['label' => 'Vizit', 'value' => "{$service['name']} · {$duration}"];
    }
}
