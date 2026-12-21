<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use App\Http\Middleware\EnsureInternalNetwork;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * Kitalált katalógus a három keresési úthoz: két foglalható felső kategória, egy almenü, valamint
 * letiltott ág, archivált és csak személyzeti szolgáltatás; egy csak belsőleg látható és egy inaktív munkatárs.
 *
 * @return array<string, Category|Service|Staff>
 */
function guestCatalog(): array
{
    $exams = Category::factory()->create(['name' => 'Vizsgálatok', 'sort_order' => 1]);
    $skin = Category::factory()->for($exams, 'parent')->create(['name' => 'Bőrgyógyászat', 'sort_order' => 1]);
    $errands = Category::factory()->create(['name' => 'Rövid ügyintézés', 'sort_order' => 2]);
    $disabled = Category::factory()->inactive()->create(['name' => 'Letiltott', 'sort_order' => 3]);

    $catalog = [
        'exams' => $exams,
        'skin' => $skin,
        'errands' => $errands,
        'disabled' => $disabled,
        'skinExam' => Service::factory()->for($skin)->create(['name' => 'Bőrvizsgálat', 'sort_order' => 1]),
        'checkup' => Service::factory()->for($exams)->manualApproval()->create(['name' => 'Betegvizsgálat', 'duration_min' => 30, 'sort_order' => 2]),
        'surgery' => Service::factory()->for($exams)->internal()->create(['name' => 'Kisműtét', 'sort_order' => 3]),
        'archived' => Service::factory()->for($exams)->archived()->create(['name' => 'Régi vizsgálat', 'sort_order' => 4]),
        'medicine' => Service::factory()->for($errands)->create(['name' => 'Gyógyszervásárlás', 'duration_min' => 5]),
        'hidden' => Service::factory()->for($disabled)->create(['name' => 'Rejtett vizit']),
        'anna' => Staff::factory()->create(['display_name' => 'dr. Minta Anna']),
        'bela' => Staff::factory()->create(['display_name' => 'dr. Próba Béla']),
        'internalOnly' => Staff::factory()->create(['display_name' => 'dr. Belső Csilla', 'online_visible' => false]),
        'inactive' => Staff::factory()->inactive()->create(['display_name' => 'dr. Inaktív Dénes']),
    ];

    foreach (['skinExam', 'checkup', 'surgery', 'archived', 'hidden'] as $service) {
        $catalog[$service]->staff()->attach([$catalog['anna']->id, $catalog['internalOnly']->id, $catalog['inactive']->id]);
    }
    $catalog['skinExam']->staff()->attach($catalog['bela']);
    $catalog['medicine']->staff()->attach($catalog['bela']);

    return $catalog;
}

/**
 * @return array<string, mixed>
 */
function guestServiceOption(Service $service, string $href): array
{
    return [
        'kind' => 'service', 'id' => $service->id, 'name' => $service->name, 'durationMin' => $service->duration_min,
        'approvalMode' => $service->approval_mode->value, 'href' => $href,
    ];
}

/**
 * @return array<string, mixed>
 */
function choosePage(TestResponse $response): array
{
    return $response->assertOk()->assertInertia(fn ($page) => $page->component('Gazdi/Choose'))->inertiaProps();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00', 'Europe/Budapest'));
    // Minden próba a nyilvános bejáraton, külső címről fut.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, '1');
});

it('vizit típusa szerint a nyilvános fát adja szintenként: kategória › almenü › szolgáltatás', function () {
    $c = guestCatalog();

    $root = choosePage($this->get(route('booking.by-service')));
    expect($root['picks'])->toBe([])
        ->and($root['backHref'])->toBe(route('home'))
        ->and($root['groups'])->toEqual([['heading' => null, 'options' => [
            ['kind' => 'category', 'id' => $c['exams']->id, 'name' => 'Vizsgálatok', 'serviceNames' => ['Bőrvizsgálat', 'Betegvizsgálat'],
                'href' => route('booking.by-service', ['kategoria' => $c['exams']->id])],
            ['kind' => 'category', 'id' => $c['errands']->id, 'name' => 'Rövid ügyintézés', 'serviceNames' => ['Gyógyszervásárlás'],
                'href' => route('booking.by-service', ['kategoria' => $c['errands']->id])],
        ]]]);

    $exams = choosePage($this->get(route('booking.by-service', ['kategoria' => $c['exams']->id])));
    expect($exams['picks'])->toBe([['label' => 'Kategória', 'value' => 'Vizsgálatok']])
        ->and($exams['backHref'])->toBe(route('booking.by-service'))
        ->and($exams['groups'])->toEqual([['heading' => null, 'options' => [
            ['kind' => 'category', 'id' => $c['skin']->id, 'name' => 'Bőrgyógyászat', 'serviceNames' => ['Bőrvizsgálat'],
                'href' => route('booking.by-service', ['kategoria' => $c['skin']->id])],
            guestServiceOption($c['checkup'], route('booking.by-service.staff', ['szolgaltatas' => $c['checkup']->id])),
        ]]]);

    $skin = choosePage($this->get(route('booking.by-service', ['kategoria' => $c['skin']->id])));
    expect($skin['picks'])->toBe([['label' => 'Kategória', 'value' => 'Vizsgálatok › Bőrgyógyászat']])
        ->and($skin['backHref'])->toBe(route('booking.by-service', ['kategoria' => $c['exams']->id]))
        ->and($skin['groups'][0]['options'])->toEqual([
            guestServiceOption($c['skinExam'], route('booking.by-service.staff', ['szolgaltatas' => $c['skinExam']->id])),
        ]);
});

it('a szolgáltatás után csak a nyilvános munkatársai és a „Bárki” jön, az időpontválasztásra mutatva', function () {
    $c = guestCatalog();

    $props = choosePage($this->get(route('booking.by-service.staff', ['szolgaltatas' => $c['skinExam']->id])));

    expect($props['picks'])->toBe([['label' => 'Vizit', 'value' => 'Bőrvizsgálat · 20 perc']])
        ->and($props['backHref'])->toBe(route('booking.by-service', ['kategoria' => $c['skin']->id]))
        ->and($props['groups'])->toEqual([['heading' => null, 'options' => [
            ['kind' => 'staff', 'id' => $c['anna']->id, 'name' => 'dr. Minta Anna', 'serviceNames' => [],
                'href' => route('booking.slots', ['szolgaltatas' => $c['skinExam']->id, 'munkatars' => $c['anna']->id])],
            ['kind' => 'staff', 'id' => $c['bela']->id, 'name' => 'dr. Próba Béla', 'serviceNames' => [],
                'href' => route('booking.slots', ['szolgaltatas' => $c['skinExam']->id, 'munkatars' => $c['bela']->id])],
            ['kind' => 'anyone', 'href' => route('booking.slots', ['szolgaltatas' => $c['skinExam']->id, 'munkatars' => 'barki'])],
        ]]])
        ->and($props['groups'][0]['options'][2]['href'])->toEndWith('munkatars=barki');

    expect(choosePage($this->get(route('booking.by-service.staff', ['szolgaltatas' => $c['checkup']->id])))['picks'])
        ->toBe([['label' => 'Vizit', 'value' => 'Betegvizsgálat · 30 perc']]);
});

it('munkatárs szerint csak az online látható munkatársak jönnek, a nyilvános szolgáltatásaikkal a fa sorrendjében', function () {
    $c = guestCatalog();

    $props = choosePage($this->get(route('booking.by-staff')));

    expect($props['backHref'])->toBe(route('home'))
        ->and($props['groups'])->toEqual([['heading' => null, 'options' => [
            ['kind' => 'staff', 'id' => $c['anna']->id, 'name' => 'dr. Minta Anna', 'serviceNames' => ['Bőrvizsgálat', 'Betegvizsgálat'],
                'href' => route('booking.by-staff.services', ['munkatars' => $c['anna']->id])],
            ['kind' => 'staff', 'id' => $c['bela']->id, 'name' => 'dr. Próba Béla', 'serviceNames' => ['Bőrvizsgálat', 'Gyógyszervásárlás'],
                'href' => route('booking.by-staff.services', ['munkatars' => $c['bela']->id])],
        ]]]);

    $services = choosePage($this->get(route('booking.by-staff.services', ['munkatars' => $c['bela']->id])));
    $slots = fn (Service $service): string => route('booking.slots', ['szolgaltatas' => $service->id, 'munkatars' => $c['bela']->id]);

    expect($services['picks'])->toBe([['label' => 'Munkatárs', 'value' => 'dr. Próba Béla']])
        ->and($services['backHref'])->toBe(route('booking.by-staff'))
        ->and($services['groups'])->toEqual([
            ['heading' => 'Vizsgálatok', 'options' => [guestServiceOption($c['skinExam'], $slots($c['skinExam']))]],
            ['heading' => 'Rövid ügyintézés', 'options' => [guestServiceOption($c['medicine'], $slots($c['medicine']))]],
        ]);
});

it('a legkorábbi út a nyilvános szolgáltatásokat adja időtartam szerinti sávokban, a találatra mutatva', function () {
    $c = guestCatalog();

    $props = choosePage($this->get(route('booking.earliest')));
    // Beosztás nélkül nincs szabad kezdés: earliestAt null.
    $option = fn (Service $service): array => [
        ...guestServiceOption($service, route('booking.earliest.result', ['szolgaltatas' => $service->id])),
        'earliestAt' => null,
    ];

    expect($props['earliest'])->toBeTrue()
        ->and($props['picks'])->toBe([])
        ->and($props['backHref'])->toBe(route('home'))
        ->and($props['groups'])->toEqual([
            ['heading' => '5 perces', 'options' => [$option($c['medicine'])]],
            ['heading' => '20 perces', 'options' => [$option($c['skinExam'])]],
            ['heading' => '30 perces', 'options' => [$option($c['checkup'])]],
        ]);
});

it('nem foglalható vagy ismeretlen elemre okmegjelölés nélkül 404-et ad', function (string $route, string $key, string $value) {
    $c = guestCatalog();
    // A katalógus kulcsa helyett a nyers érték megy át (ismeretlen vagy hibás azonosító).
    $id = isset($c[$value]) ? $c[$value]->id : $value;

    $this->get(route($route, [$key => $id]))->assertNotFound();
})->with([
    'letiltott kategória' => ['booking.by-service', 'kategoria', 'disabled'],
    'ismeretlen kategória' => ['booking.by-service', 'kategoria', '999999'],
    'hibás kategória' => ['booking.by-service', 'kategoria', 'abc'],
    'szolgáltatás kategóriaként' => ['booking.by-service', 'kategoria', 'skinExam'],
    'archivált szolgáltatás' => ['booking.by-service.staff', 'szolgaltatas', 'archived'],
    'letiltott ág szolgáltatása' => ['booking.by-service.staff', 'szolgaltatas', 'hidden'],
    'csak személyzeti szolgáltatás' => ['booking.by-service.staff', 'szolgaltatas', 'surgery'],
    'ismeretlen szolgáltatás' => ['booking.by-service.staff', 'szolgaltatas', '999999'],
    'hiányzó szolgáltatás' => ['booking.by-service.staff', 'mas', '1'],
    'csak belsőleg látható munkatárs' => ['booking.by-staff.services', 'munkatars', 'internalOnly'],
    'inaktív munkatárs' => ['booking.by-staff.services', 'munkatars', 'inactive'],
    'ismeretlen munkatárs' => ['booking.by-staff.services', 'munkatars', '999999'],
]);

it('a letiltott ág, az archivált és a csak személyzeti szolgáltatás egyik úton sem jelenik meg', function () {
    $c = guestCatalog();

    $pages = [
        $this->get(route('booking.by-service')),
        $this->get(route('booking.by-service', ['kategoria' => $c['exams']->id])),
        $this->get(route('booking.by-staff')),
        $this->get(route('booking.by-staff.services', ['munkatars' => $c['anna']->id])),
        $this->get(route('booking.earliest')),
    ];

    foreach ($pages as $page) {
        expect(json_encode(choosePage($page)['groups']))
            ->not->toContain('Letiltott')
            ->not->toContain('Rejtett vizit')
            ->not->toContain('Régi vizsgálat')
            ->not->toContain('Kisműtét')
            ->not->toContain('dr. Belső Csilla')
            ->not->toContain('dr. Inaktív Dénes');
    }
});

it('a propsokban nincs vizit, gazdi vagy panasz', function () {
    $c = guestCatalog();
    $appointment = Appointment::factory()->for($c['anna'])->for($c['skinExam'])->create();
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Teszt Gazdi', 'pet_name' => 'Pamacs', 'email' => 'gazdi@example.test', 'optional_note' => 'Sántít a bal hátsó lábára',
    ]);

    foreach ([
        route('booking.by-service.staff', ['szolgaltatas' => $c['skinExam']->id]),
        route('booking.by-staff.services', ['munkatars' => $c['anna']->id]),
        route('booking.by-staff'),
    ] as $url) {
        expect(json_encode(choosePage($this->get($url))))
            ->not->toContain('Teszt Gazdi')
            ->not->toContain('Pamacs')
            ->not->toContain('gazdi@example.test')
            ->not->toContain('Sántít')
            ->not->toContain($appointment->public_id);
    }
});

it('a kezdőoldal három bejegyzése a valódi keresési utakra mutat', function () {
    $this->get(route('home'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('entries.byService', route('booking.by-service'))
        ->where('entries.byStaff', route('booking.by-staff'))
        ->where('entries.earliest', route('booking.earliest')));
});

// A 08 óta valódi lépések (BookingSlotsTest): szolgáltatás nélkül nincs mit mutatni.
it('az időpontlépések szolgáltatás nélkül 404-et adnak', function (string $method, string $route) {
    $this->{$method}(route($route))->assertNotFound();
})->with([
    ['get', 'booking.slots'],
    ['get', 'booking.earliest.result'],
]);

it('egy percen belül a 61. oldallekérés 429-et ad, magyar üzenettel', function () {
    for ($request = 1; $request <= 60; $request++) {
        $this->get(route('booking.by-staff'))->assertOk();
    }

    $this->get(route('booking.earliest'))
        ->assertTooManyRequests()
        ->assertSee('Túl sok kérés')
        ->assertSee('Kérjük, várjon egy percet, és próbálja újra.');

    $this->travel(61)->seconds();
    $this->get(route('booking.by-staff'))->assertOk();
});
