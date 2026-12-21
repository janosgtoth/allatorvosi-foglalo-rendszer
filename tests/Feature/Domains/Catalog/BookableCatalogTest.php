<?php

use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceVisibility;
use App\Domains\Staff\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * Kategória › almenü › szolgáltatás ág, egy fiókos, jogosult munkatárssal (kitalált adatok).
 *
 * @return array{root: Category, middle: Category, service: Service, staff: Staff, user: User}
 */
function bookableBranch(): array
{
    $root = Category::factory()->create(['name' => 'Vizsgálatok']);
    $middle = Category::factory()->for($root, 'parent')->create(['name' => 'Bőrgyógyászat']);
    $service = Service::factory()->for($middle)->create(['name' => 'Bőrvizsgálat']);
    $user = User::factory()->staff()->create();
    $staff = Staff::factory()->for($user)->create();
    $service->staff()->attach($staff);

    return compact('root', 'middle', 'service', 'staff', 'user');
}

/**
 * A foglalhatósági őr hibái; üres, ha átengedi.
 *
 * @return array<string, list<string>>
 */
function bookingErrors(Service $service, Staff $staff, Channel $channel): array
{
    try {
        app(BookableCatalog::class)->assertBookable($service, $staff, $channel);

        return [];
    } catch (ValidationException $exception) {
        return $exception->errors();
    }
}

/**
 * A napi nézet kézi foglalási listájának azonosítói.
 *
 * @return list<int>
 */
function bookingServiceIds(TestResponse $response): array
{
    return array_column($response->assertOk()->inertiaProps('bookingServices'), 'id');
}

const CATALOG_NOT_BOOKABLE = ['service_id' => ['Ez a vizittípus most nem foglalható.']];
const CATALOG_NOT_PERFORMED = ['staff_id' => ['A kiválasztott munkatárs ezt a vizitet nem végzi.']];

it('a háromszintű ág végpontja a nyilvános fában három szinten megjelenik és foglalható', function () {
    ['root' => $root, 'middle' => $middle, 'service' => $service, 'staff' => $staff] = bookableBranch();

    expect(app(BookableCatalog::class)->publicTree())->toEqual([[
        'kind' => 'category', 'id' => $root->id, 'name' => 'Vizsgálatok', 'children' => [[
            'kind' => 'category', 'id' => $middle->id, 'name' => 'Bőrgyógyászat', 'children' => [[
                'kind' => 'service', 'id' => $service->id, 'name' => 'Bőrvizsgálat', 'durationMin' => 20,
                'approvalMode' => $service->approval_mode, 'staffIds' => [$staff->id],
            ]],
        ]],
    ]])
        ->and(bookingErrors($service, $staff, Channel::Public))->toBe([])
        ->and(bookingErrors($service, $staff, Channel::Staff))->toBe([]);
});

it('a letiltott ág és az archivált szolgáltatás sehol sem foglalható, visszakapcsolás után újra igen', function (Closure $disable, Closure $enable) {
    $branch = bookableBranch();
    $catalog = app(BookableCatalog::class);
    $disable($branch);

    expect($catalog->publicTree())->toBe([])
        ->and(bookingErrors($branch['service'], $branch['staff'], Channel::Public))->toBe(CATALOG_NOT_BOOKABLE)
        ->and(bookingErrors($branch['service'], $branch['staff'], Channel::Staff))->toBe(CATALOG_NOT_BOOKABLE)
        ->and(bookingServiceIds($this->actingAs($branch['user'])->get(route('staff.day'))))->toBe([]);

    $enable($branch);

    expect($catalog->publicTree())->toHaveCount(1)
        ->and(bookingErrors($branch['service'], $branch['staff'], Channel::Public))->toBe([])
        ->and(bookingServiceIds($this->actingAs($branch['user'])->get(route('staff.day'))))->toBe([$branch['service']->id]);
})->with([
    'inaktív középső kategória' => [
        fn (array $branch) => $branch['middle']->update(['active' => false]),
        fn (array $branch) => $branch['middle']->update(['active' => true]),
    ],
    'archivált szolgáltatás' => [
        fn (array $branch) => $branch['service']->update(['archived_at' => now()]),
        fn (array $branch) => $branch['service']->update(['archived_at' => null]),
    ],
]);

it('a belső láthatóságú szolgáltatás csak a személyzeti csatornán foglalható', function () {
    ['service' => $service, 'staff' => $staff] = bookableBranch();
    $service->update(['visibility' => ServiceVisibility::Internal]);

    expect(app(BookableCatalog::class)->publicTree())->toBe([])
        ->and(bookingErrors($service, $staff, Channel::Public))->toBe(CATALOG_NOT_BOOKABLE)
        ->and(bookingErrors($service, $staff, Channel::Staff))->toBe([]);
});

it('a jogosult munkatárs nélküli szolgáltatás és a csak ilyet tartalmazó ág rejtett', function () {
    ['root' => $root, 'service' => $bookable] = bookableBranch();
    $orphanInBranch = Service::factory()->for($bookable->category)->create();
    $orphanBranch = Category::factory()->create();
    Service::factory()->for(Category::factory()->for($orphanBranch, 'parent'))->create();

    $tree = app(BookableCatalog::class)->publicTree();

    expect($tree)->toHaveCount(1)
        ->and($tree[0]['id'])->toBe($root->id)
        ->and(array_column($tree[0]['children'][0]['children'], 'id'))->toBe([$bookable->id])
        ->and(bookingErrors($orphanInBranch, Staff::factory()->create(), Channel::Staff))->toBe(CATALOG_NOT_BOOKABLE);
});

it('csak a jogosult munkatárs alkalmas, a nyilvános csatornán csak az aktív és online látható', function () {
    ['service' => $service, 'staff' => $staffA] = bookableBranch();
    $staffB = Staff::factory()->create();
    $hidden = Staff::factory()->create(['online_visible' => false]);
    $inactive = Staff::factory()->inactive()->create();
    $service->staff()->attach([$inactive->id, $hidden->id]);
    $catalog = app(BookableCatalog::class);

    expect($catalog->eligibleStaff($service, Channel::Public)->modelKeys())->toBe([$staffA->id])
        ->and($catalog->eligibleStaff($service, Channel::Staff)->modelKeys())->toBe([$staffA->id, $hidden->id])
        ->and(bookingErrors($service, $staffB, Channel::Public))->toBe(CATALOG_NOT_PERFORMED)
        ->and(bookingErrors($service, $staffB, Channel::Staff))->toBe(CATALOG_NOT_PERFORMED)
        ->and(bookingErrors($service, $hidden, Channel::Public))->toBe(CATALOG_NOT_PERFORMED)
        ->and(bookingErrors($service, $hidden, Channel::Staff))->toBe([])
        ->and(bookingErrors($service, $inactive, Channel::Staff))->toBe(CATALOG_NOT_PERFORMED);
});

it('munkatárs szerint csak az általa végezhető nyilvános szolgáltatások ága látszik', function () {
    ['root' => $rootA, 'staff' => $staffA] = bookableBranch();
    $staffB = Staff::factory()->create();
    $rootB = Category::factory()->create();
    $serviceB = Service::factory()->for($rootB)->create();
    $serviceB->staff()->attach($staffB);
    Service::factory()->internal()->for($rootB)->create()->staff()->attach($staffB);
    $catalog = app(BookableCatalog::class);

    expect(array_column($catalog->publicTree(), 'id'))->toEqualCanonicalizing([$rootA->id, $rootB->id])
        ->and(array_column($catalog->publicTree($staffA), 'id'))->toBe([$rootA->id])
        ->and($catalog->publicTree($staffB))->toBe([[
            'kind' => 'category', 'id' => $rootB->id, 'name' => $rootB->name, 'children' => [[
                'kind' => 'service', 'id' => $serviceB->id, 'name' => $serviceB->name, 'durationMin' => 20,
                'approvalMode' => $serviceB->approval_mode, 'staffIds' => [$staffB->id],
            ]],
        ]]);
});

it('szülőnként a közös sort_order szerint rendez', function () {
    ['root' => $root, 'staff' => $staff] = bookableBranch();
    $root->children()->first()->update(['sort_order' => 2]);
    $first = Service::factory()->for($root)->create(['sort_order' => 1]);
    $last = Service::factory()->for($root)->create(['sort_order' => 3]);
    $first->staff()->attach($staff);
    $last->staff()->attach($staff);

    expect(array_column(app(BookableCatalog::class)->publicTree()[0]['children'], 'kind'))->toBe(['service', 'category', 'service'])
        ->and(app(BookableCatalog::class)->publicTree()[0]['children'][0]['id'])->toBe($first->id);
});

it('a fa lekérdezésszáma nem függ a szolgáltatások számától', function () {
    $countQueries = function (int $services): int {
        Service::query()->delete();
        $staff = Staff::factory()->create();
        foreach (range(1, $services) as $index) {
            Service::factory()->for(Category::factory()->for(Category::factory(), 'parent'))->create()->staff()->attach($staff);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(app(BookableCatalog::class)->publicTree())->toHaveCount($services);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($countQueries(3))->toBe($countQueries(30));
});
