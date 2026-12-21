<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceMenu;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00', 'Europe/Budapest'));
    $this->admin = User::factory()->admin()->create();
});

it('a vendéget a bejelentkezésre küldi', function () {
    $this->get(route('admin.services.index'))->assertRedirect(route('login'));
});

it('a munkatársnak 403-at ad minden szolgáltatásmenü-útvonalon', function (string $method, Closure $url) {
    $this->actingAs(User::factory()->staff()->create())->{$method}($url(), [])->assertForbidden();
})->with([
    'menü' => ['get', fn () => route('admin.services.index')],
    'új szolgáltatás' => ['post', fn () => route('admin.services.store')],
    'szolgáltatás módosítása' => ['patch', fn () => route('admin.services.update', Service::factory()->create())],
    'sorrend' => ['post', fn () => route('admin.services.reorder')],
    'új kategória' => ['post', fn () => route('admin.categories.store')],
    'kategória módosítása' => ['patch', fn () => route('admin.categories.update', Category::factory()->create())],
]);

it('HTTP-n háromszintű ágat hoz létre, és a menü három szinten mutatja (ATVETEL 02 · 1.)', function () {
    $doctor = Staff::factory()->create(['display_name' => 'dr. Ágas Aranka']);

    $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => 'Vizsgálatok'])
        ->assertRedirect(route('admin.services.index'))
        ->assertInertiaFlash('toast.message', 'Mentve: Vizsgálatok');
    $root = Category::where('name', 'Vizsgálatok')->sole();

    $this->post(route('admin.categories.store'), ['name' => 'Kontrollok', 'parent_id' => $root->id])->assertSessionHasNoErrors();
    $submenu = Category::where('name', 'Kontrollok')->sole();

    $this->post(route('admin.services.store'), [
        'name' => 'Kontroll',
        'category_id' => $submenu->id,
        'duration_min' => 30,
        'visibility' => 'public',
        'approval_mode' => 'manual',
        'staff_ids' => [$doctor->id],
    ])->assertSessionHasNoErrors();

    $this->get(route('admin.services.index'))->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Services', shouldExist: true)
        ->where('tree.0.name', 'Vizsgálatok')
        ->where('tree.0.children.0.kind', 'category')
        ->where('tree.0.children.0.name', 'Kontrollok')
        ->where('tree.0.children.0.children.0.kind', 'service')
        ->where('tree.0.children.0.children.0.name', 'Kontroll')
        ->where('tree.0.children.0.children.0.durationMin', 30)
        ->where('tree.0.children.0.children.0.staffIds', [$doctor->id])
        ->where('tree.0.children.0.children.0.active', true)
        ->where('staff.0.displayName', 'dr. Ágas Aranka')
        ->where('conflicts', []));
});

it('a menüben az inaktív kategória és az archivált szolgáltatás is szerepel', function () {
    $category = Category::factory()->inactive()->create();
    Service::factory()->archived()->for($category)->create();
    Staff::factory()->inactive()->create();

    $this->actingAs($this->admin)->get(route('admin.services.index'))->assertInertia(fn (Assert $page) => $page
        ->where('tree.0.active', false)
        ->where('tree.0.children.0.active', false)
        ->has('staff', 0));
});

it('a körkörös szülőt 422-vel, a felület szövegével utasítja el, és a fa változatlan', function (Closure $parent) {
    $root = Category::factory()->create();
    $child = Category::factory()->for($root, 'parent')->create();

    $this->actingAs($this->admin)
        ->patchJson(route('admin.categories.update', $root), ['parent_id' => $parent($root, $child)->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['parent_id' => Category::CIRCULAR_PARENT_ERROR]);

    expect($root->fresh()->parent_id)->toBeNull()
        ->and($child->fresh()->parent_id)->toBe($root->id);
})->with([
    'saját maga' => [fn (Category $root) => $root],
    'saját almenüje' => [fn (Category $root, Category $child) => $child],
]);

it('két admin elavult fával sem tehet két kategóriát kölcsönösen egymás alá', function () {
    $first = Category::factory()->create();
    $second = Category::factory()->create();

    $this->actingAs($this->admin)->patch(route('admin.categories.update', $first), ['parent_id' => $second->id])
        ->assertSessionHasNoErrors();

    // A második admin még a régi fát látja, ahol mindkettő gyökérkategória.
    $this->actingAs(User::factory()->admin()->create())
        ->patchJson(route('admin.categories.update', $second), ['parent_id' => $first->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['parent_id' => Category::CIRCULAR_PARENT_ERROR]);

    expect($second->fresh()->parent_id)->toBeNull();
});

it('a hibás mezőkre a felület magyar szövegét adja', function (array $input, string $field, string $message) {
    $category = Category::factory()->create();
    Staff::factory()->inactive()->create(['id' => 9001]);

    $this->actingAs($this->admin)->postJson(route('admin.services.store'), [
        'name' => 'Fogkő-eltávolítás',
        'category_id' => $category->id,
        'duration_min' => 20,
        'visibility' => 'public',
        'approval_mode' => 'manual',
        ...$input,
    ])->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
})->with([
    '0 perc' => [['duration_min' => 0], 'duration_min', 'A hossz legalább 1 perc, egész számmal.'],
    '-10 perc' => [['duration_min' => -10], 'duration_min', 'A hossz legalább 1 perc, egész számmal.'],
    'abc perc' => [['duration_min' => 'abc'], 'duration_min', 'A hossz legalább 1 perc, egész számmal.'],
    'üres név' => [['name' => '  '], 'name', 'Adjon meg nevet!'],
    'kategória nélkül' => [['category_id' => null], 'category_id', 'Válassza ki, melyik kategóriába tartozik!'],
    'nem létező kategória' => [['category_id' => 999999], 'category_id', 'A választott kategória nem létezik.'],
    'nem létező munkatárs' => [['staff_ids' => [999999]], 'staff_ids.0', 'Csak aktív munkatárs választható.'],
    'inaktív munkatárs' => [['staff_ids' => [9001]], 'staff_ids.0', 'Csak aktív munkatárs választható.'],
]);

it('az 5 perces hosszt elfogadja (Rövid ügyintézés)', function () {
    $category = Category::factory()->create();

    $this->actingAs($this->admin)->post(route('admin.services.store'), [
        'name' => 'Gyógyszervásárlás',
        'category_id' => $category->id,
        'duration_min' => 5,
        'visibility' => 'public',
        'approval_mode' => 'manual',
    ])->assertSessionHasNoErrors();

    expect(Service::where('name', 'Gyógyszervásárlás')->sole()->duration_min)->toBe(5);
});

it('az átnevezés és a hosszváltozás nem nyúl a meglévő vizithez', function () {
    $service = Service::factory()->create(['name' => 'Kontroll', 'duration_min' => 30]);
    $appointment = Appointment::factory()->for($service)->at('2027-01-13 16:00')->create();
    $before = $appointment->fresh()->only(['service_name', 'duration_min', 'starts_at', 'ends_at']);

    $this->actingAs($this->admin)
        ->patch(route('admin.services.update', $service), ['name' => 'Kontrollvizsgálat', 'duration_min' => 45])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Mentve: Kontrollvizsgálat');

    expect($service->fresh()->only(['name', 'duration_min']))->toBe(['name' => 'Kontrollvizsgálat', 'duration_min' => 45])
        ->and($appointment->fresh()->only(['service_name', 'duration_min', 'starts_at', 'ends_at']))->toEqual($before)
        ->and($before['service_name'])->toBe('Kontroll');
});

it('a szolgáltatás archiválható jövőbeli vizittel, a vizit megmarad, és visszaállítható', function () {
    $service = Service::factory()->create(['name' => 'Kontroll']);
    $appointment = Appointment::factory()->for($service)->at('2027-01-13 16:00')->create();
    Appointment::factory()->for($service)->at('2027-01-13 17:00')->pending()->create();
    Appointment::factory()->for($service)->at('2027-01-13 18:00')->cancelled()->create();
    Appointment::factory()->for($service)->at('2027-01-04 16:00')->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.services.update', $service), ['active' => false])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Archiválva: Kontroll. A gazdi nem látja; 2 jövőbeli vizit megmarad.');

    expect($service->fresh()->archived_at)->not->toBeNull()
        ->and($appointment->fresh()->status->value)->toBe('confirmed');

    $this->patch(route('admin.services.update', $service), ['active' => true])
        ->assertInertiaFlash('toast.message', 'Visszaállítva: Kontroll.');

    expect($service->fresh()->archived_at)->toBeNull();
});

it('a kategória archiválása a leszármazott szolgáltatások jövőbeli vizitjeit számolja', function () {
    $root = Category::factory()->create(['name' => 'Vizsgálatok']);
    $submenu = Category::factory()->for($root, 'parent')->create();
    $service = Service::factory()->for($submenu)->create();
    $appointment = Appointment::factory()->for($service)->at('2027-01-13 16:00')->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.categories.update', $root), ['active' => false])
        ->assertInertiaFlash('toast.message', 'Archiválva: Vizsgálatok. A gazdi nem látja; 1 jövőbeli vizit megmarad.');

    expect($root->fresh()->active)->toBeFalse()
        ->and($appointment->fresh()->status->value)->toBe('confirmed');

    $this->patch(route('admin.categories.update', $root), ['active' => true])
        ->assertInertiaFlash('toast.message', 'Visszaállítva: Vizsgálatok.');

    expect($root->fresh()->active)->toBeTrue();
});

it('jövőbeli függő vizit mellett a munkatárs nem vehető ki, és az ütközéslista személyes adat nélkül jön', function () {
    [$anna, $bela] = Staff::factory()->count(2)->create();
    $service = Service::factory()->create(['name' => 'Kontroll']);
    $service->staff()->sync([$anna->id, $bela->id]);
    $appointment = Appointment::factory()->for($service)->for($anna)->at('2027-01-13 16:00')->pending()->create();
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Ütközés Ödönke',
        'pet_name' => 'Zsömlekutya',
        'email' => 'utkozes.odonke@example.test',
        'optional_note' => 'Sántít a hátsó lábára',
    ]);

    $response = $this->actingAs($this->admin)->followingRedirects()
        ->patch(route('admin.services.update', $service), ['name' => 'Új név', 'staff_ids' => [$bela->id]]);

    $response->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Services')
        ->has('errors.staff_ids')
        ->has('conflicts', 1)
        ->where('conflicts.0.publicId', $appointment->public_id)
        ->where('conflicts.0.staffId', $anna->id)
        ->where('conflicts.0.startsAt', '2027-01-13T16:00:00+01:00')
        ->where('conflicts.0.serviceName', 'Kontroll')
        ->where('conflicts.0.status', 'pending')
        ->where('conflicts.0.reason', ServiceMenu::STAFF_REMOVAL_REASON));
    $response->assertDontSee('Ütközés Ödönke')->assertDontSee('Zsömlekutya')
        ->assertDontSee('utkozes.odonke@example.test')->assertDontSee('Sántít');

    expect($service->fresh()->name)->toBe('Kontroll')
        ->and($service->staff()->pluck('staff.id')->sort()->values()->all())->toBe([$anna->id, $bela->id]);
});

it('múltbeli vagy lemondott vizit mellett a munkatárs kivehető', function (string $state) {
    [$anna, $bela] = Staff::factory()->count(2)->create();
    $service = Service::factory()->create();
    $service->staff()->sync([$anna->id, $bela->id]);
    $factory = Appointment::factory()->for($service)->for($anna);
    ($state === 'múltbeli' ? $factory->at('2027-01-04 16:00') : $factory->at('2027-01-13 16:00')->cancelled())->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.services.update', $service), ['staff_ids' => [$bela->id]])
        ->assertSessionHasNoErrors();

    expect($service->staff()->pluck('staff.id')->all())->toBe([$bela->id]);
})->with(['múltbeli', 'lemondott']);

it('a menü válaszában nincs gazdi- és kisállatadat', function () {
    $appointment = Appointment::factory()->create();
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Fa Fanni Felicitász',
        'pet_name' => 'Gombócmacska',
        'email' => 'fa.fanni@example.test',
        'optional_note' => 'Nem eszik két napja',
    ]);

    $this->actingAs($this->admin)->get(route('admin.services.index'))
        ->assertOk()
        ->assertDontSee('Fa Fanni Felicitász')->assertDontSee('Gombócmacska')
        ->assertDontSee('fa.fanni@example.test')->assertDontSee('Nem eszik');
});

it('vegyes testvérlistában egy hellyel mozgat, és a szélső elem nem mozdul', function () {
    $root = Category::factory()->create();
    $first = Service::factory()->for($root)->create(['name' => 'Első', 'sort_order' => 1]);
    $submenu = Category::factory()->for($root, 'parent')->create(['name' => 'Almenü', 'sort_order' => 2]);
    $last = Service::factory()->for($root)->create(['name' => 'Utolsó', 'sort_order' => 3]);
    $names = fn (): array => app(ServiceMenu::class)->siblings($root->id)->pluck('name')->all();

    $this->actingAs($this->admin);
    $this->post(route('admin.services.reorder'), ['kind' => 'category', 'id' => $submenu->id, 'direction' => -1])->assertRedirect(route('admin.services.index'));
    expect($names())->toBe(['Almenü', 'Első', 'Utolsó']);

    $this->post(route('admin.services.reorder'), ['kind' => 'service', 'id' => $first->id, 'direction' => 1]);
    expect($names())->toBe(['Almenü', 'Utolsó', 'Első']);

    $this->post(route('admin.services.reorder'), ['kind' => 'service', 'id' => $first->id, 'direction' => 1]);
    $this->post(route('admin.services.reorder'), ['kind' => 'category', 'id' => $submenu->id, 'direction' => -1]);
    expect($names())->toBe(['Almenü', 'Utolsó', 'Első'])
        ->and($last->fresh()->sort_order)->toBe(2);
});

it('az áthelyezett elem az új szülő végére kerül', function () {
    $from = Category::factory()->create();
    $to = Category::factory()->create();
    Service::factory()->for($to)->create(['name' => 'Meglévő', 'sort_order' => 4]);
    $moved = Service::factory()->for($from)->create(['name' => 'Áthelyezett']);

    $this->actingAs($this->admin)
        ->patch(route('admin.services.update', $moved), ['category_id' => $to->id])
        ->assertSessionHasNoErrors();

    expect(app(ServiceMenu::class)->siblings($to->id)->pluck('name')->all())->toBe(['Meglévő', 'Áthelyezett']);
});
