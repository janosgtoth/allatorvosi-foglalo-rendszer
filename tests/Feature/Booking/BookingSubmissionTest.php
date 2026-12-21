<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Catalog\Service;
use App\Mail\BookingConfirmed;
use App\Mail\BookingRequestReceived;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

const BS_COMPLAINT = 'Titkos panasz: két napja köhög.';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    $this->day = Atvetel03Day::create();
    Mail::fake();
    // A nyilvános bejárat: külső címről.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
});

/** @return array<string, mixed> kitalált adatlap, új állat */
function bsForm(array $overrides = []): array
{
    return [
        'ownerName' => 'Kitalált Kornélia',
        'petName' => 'Pöttyös',
        'returning' => false,
        'species' => 'dog',
        'email' => 'kitalalt.kornelia@example.test',
        'note' => BS_COMPLAINT,
        ...$overrides,
    ];
}

/** A 08 hivatkozása a választott kezdésre, A-nál. */
function bsDetailsHref(Service $service, string $localTime): string
{
    return route('booking.details', [
        'szolgaltatas' => $service->id,
        'munkatars' => test()->day->staffA->id,
        'kezdes' => CarbonImmutable::parse(Atvetel03Day::DATE.' '.$localTime, 'Europe/Budapest')->toIso8601String(),
    ]);
}

/** Választás és adatlap; a válasz a vázlat beküldési kulcsa. */
function bsPrepare(Service $service, string $localTime, array $form = []): string
{
    test()->get(bsDetailsHref($service, $localTime))->assertRedirect(route('booking.details'));
    test()->post(route('booking.details.store'), bsForm($form))->assertRedirect(route('booking.summary'));

    return session('booking.draft.submissionKey');
}

function bsSubmit(string $key): TestResponse
{
    return test()->post(route('booking.store'), ['submissionKey' => $key]);
}

// ------------------------------------------------------------ Adatlap

it('az adatlapot a választással és a meglévő propsformával adja', function () {
    $this->get(bsDetailsHref($this->day->control, '16:10'));

    $this->get(route('booking.details'))->assertInertia(fn (Assert $page) => $page
        ->component('Gazdi/Details')
        ->where('picks.0', ['label' => 'Vizit', 'value' => 'Kontroll · 30 perc'])
        ->where('picks.1', ['label' => 'Időpont', 'startsAt' => '2027-01-13T16:10:00+01:00', 'endsAt' => '2027-01-13T16:40:00+01:00'])
        ->where('picks.2', ['label' => 'Munkatárs', 'value' => 'dr. Minta Anna'])
        ->where('details', null)
        ->where('submitUrl', route('booking.details.store'))
        ->where('backHref', route('booking.slots', ['szolgaltatas' => $this->day->control->id, 'munkatars' => $this->day->staffA->id, 'nap' => Atvetel03Day::DATE])));
});

it('nem nyilvános szolgáltatásra, alkalmatlan munkatársra vagy hibás kezdésre 404', function (Closure $query) {
    $this->get(route('booking.details', $query($this->day)))->assertNotFound();
})->with([
    'belső szolgáltatás' => [fn (Atvetel03Day $day) => ['szolgaltatas' => $day->surgery->id, 'munkatars' => $day->staffA->id, 'kezdes' => '2027-01-13T17:00:00+01:00']],
    'ismeretlen munkatárs' => [fn (Atvetel03Day $day) => ['szolgaltatas' => $day->control->id, 'munkatars' => 999999, 'kezdes' => '2027-01-13T16:10:00+01:00']],
    'hibás kezdés' => [fn (Atvetel03Day $day) => ['szolgaltatas' => $day->control->id, 'munkatars' => $day->staffA->id, 'kezdes' => 'nem-datum']],
]);

it('új állatnál a faj nélkül magyar hibát ad, és nem lép tovább', function () {
    $this->get(bsDetailsHref($this->day->control, '16:10'));

    $this->post(route('booking.details.store'), bsForm(['species' => null]))
        ->assertRedirect(route('booking.details'))
        ->assertSessionHasErrors(['species' => 'Az állatfaj megadása kötelező.']);

    expect(session('booking.draft.submissionKey'))->toBeNull();
    $this->get(route('booking.summary'))->assertRedirect(route('booking.details'));
});

it('megválaszolatlan „Járt már nálunk?” mellett csak ezt kéri, a rejtett fajmezőt nem', function () {
    $this->get(bsDetailsHref($this->day->control, '16:10'));

    $this->post(route('booking.details.store'), bsForm(['returning' => null, 'species' => null]))
        ->assertRedirect(route('booking.details'))
        ->assertSessionHasErrors('returning')
        ->assertSessionDoesntHaveErrors('species');
});

it('visszatérő állatnál faj nélkül is továbbjut', function () {
    expect(bsPrepare($this->day->control, '16:10', ['returning' => true, 'species' => null]))->toBeString();

    $this->get(route('booking.summary'))->assertInertia(fn (Assert $page) => $page
        ->component('Gazdi/Summary')
        ->where('visit.serviceName', 'Kontroll')
        ->where('visit.durationMin', 30)
        ->where('visit.approvalMode', 'auto')
        ->where('visit.staffName', 'dr. Minta Anna')
        ->where('visit.startsAt', '2027-01-13T16:10:00+01:00')
        ->where('visit.endsAt', '2027-01-13T16:40:00+01:00')
        ->where('details.returning', true)
        ->where('details.species', null)
        ->where('submitUrl', route('booking.store'))
        ->where('submissionKey', session('booking.draft.submissionKey'))
        ->where('editDetailsHref', route('booking.details')));
});

it('e-mail nélkül magyar hibát ad', function () {
    $this->get(bsDetailsHref($this->day->control, '16:10'));

    $this->post(route('booking.details.store'), bsForm(['email' => '']))
        ->assertSessionHasErrors(['email' => 'Az e-mail-cím megadása kötelező.']);
});

it('ugyanannál a szolgáltatásnál új kezdés választásakor megtartja az adatlapot', function () {
    bsPrepare($this->day->control, '16:10');
    $this->get(bsDetailsHref($this->day->control, '16:30'));

    $this->get(route('booking.details'))->assertInertia(fn (Assert $page) => $page
        ->where('details.ownerName', 'Kitalált Kornélia')
        ->where('picks.1.startsAt', '2027-01-13T16:30:00+01:00'));
});

// ------------------------------------------------------------ Levelek

it('automatikus módban visszaigazol, egy levelet küld kóddal és érkezési linkkel, és az eredmény mutatja a kódot', function () {
    bsSubmit(bsPrepare($this->day->control, '16:10'))->assertStatus(303)->assertRedirect(route('booking.result'));

    $appointment = Appointment::query()->latest('id')->firstOrFail();
    $ticket = $appointment->tickets()->sole();
    expect($appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($ticket->status->value)->toBe('reserved');

    Mail::assertSent(BookingConfirmed::class, 1);
    Mail::assertSent(BookingConfirmed::class, fn (BookingConfirmed $mail) => $mail->hasTo('kitalalt.kornelia@example.test')
        && $mail->code === $ticket->code
        && str_contains($mail->arrivalUrl, '/erkezes/'));
    Mail::assertNotSent(BookingRequestReceived::class);

    $this->get(route('booking.result'))->assertInertia(fn (Assert $page) => $page
        ->component('Gazdi/Result')
        ->where('appointment.status', 'confirmed')
        ->where('appointment.ticket.code', $ticket->code)
        ->where('staff.displayName', 'dr. Minta Anna')
        ->where('clinic.phone', config('clinic.phone'))
        ->where('homeHref', route('booking.result', ['kezdolap' => 1])));
});

it('kézi módban függő kérelem lesz, egy átvételi levéllel, kód és link nélkül', function () {
    bsSubmit(bsPrepare($this->day->examination, '16:20'))->assertRedirect(route('booking.result'));

    $appointment = Appointment::query()->latest('id')->firstOrFail();
    expect($appointment->status)->toBe(AppointmentStatus::Pending)
        ->and($appointment->tickets()->count())->toBe(0);

    Mail::assertSent(BookingRequestReceived::class, 1);
    Mail::assertSent(BookingRequestReceived::class, fn (BookingRequestReceived $mail) => ! str_contains($mail->render(), '/erkezes/'));
    Mail::assertNotSent(BookingConfirmed::class);

    $this->get(route('booking.result'))->assertInertia(fn (Assert $page) => $page
        ->where('appointment.status', 'pending')
        ->where('appointment.ticket', null));
});

// ------------------------------------------------------------ Ismétlés

it('az ismételt beküldés, az összesítő újratöltése és a vissza gomb sem foglal újra', function () {
    $key = bsPrepare($this->day->control, '16:10');
    $before = Appointment::count();

    bsSubmit($key)->assertRedirect(route('booking.result'));
    bsSubmit($key)->assertStatus(303)->assertRedirect(route('booking.result'));
    $this->get(route('booking.summary'))->assertRedirect(route('booking.result'));
    // A vissza gomb: a régi összesítő ugyanazzal a kulccsal küld újra.
    bsSubmit($key)->assertRedirect(route('booking.result'));
    $this->get(route('booking.result'))->assertOk();

    expect(Appointment::count())->toBe($before + 1);
    Mail::assertSent(BookingConfirmed::class, 1);
});

it('két munkamenet ugyanarra a kezdésre: a második Referer nélkül is a kezdés listájára jut, megőrzött adatlappal', function (string $href, bool $toAnyone) {
    bsSubmit(bsPrepare($this->day->control, '16:00'))->assertRedirect(route('booking.result'));
    $before = Appointment::count();

    $this->flushSession();
    $this->get($href)->assertRedirect(route('booking.details'));
    $this->post(route('booking.details.store'), bsForm(['ownerName' => 'Próba Péter']));
    $list = route('booking.slots', ['szolgaltatas' => $this->day->control->id, 'munkatars' => $toAnyone ? 'barki' : $this->day->staffA->id, 'nap' => Atvetel03Day::DATE]);

    bsSubmit(session('booking.draft.submissionKey'))
        ->assertRedirect($list)
        ->assertSessionHas('conflict', SlotUnavailable::notOffered()->getMessage());

    expect(Appointment::count())->toBe($before)
        ->and(session('booking.draft.submissionKey'))->toBeNull();

    $this->get($list)->assertInertia(fn (Assert $page) => $page
        ->component('Gazdi/ChooseSlot')
        ->where('conflict', SlotUnavailable::notOffered()->getMessage())
        ->where('retainedDetails.ownerName', 'Próba Péter'));
    Mail::assertSent(BookingConfirmed::class, 1);
})->with([
    // A 08 valódi hivatkozásai a 16:00-s kezdésre, a foglalás előtt kiolvasva.
    '„Bárki” lista' => [fn () => test()->get(route('booking.slots', ['szolgaltatas' => test()->day->control->id, 'munkatars' => 'barki', 'nap' => Atvetel03Day::DATE]))->inertiaProps('slots.0.href'), true],
    'legkorábbi találat' => [fn () => test()->get(route('booking.earliest.result', ['szolgaltatas' => test()->day->control->id]))->inertiaProps('options.0.href'), true],
    'hamis mod érték' => [fn () => bsDetailsHref(test()->day->control, '16:00').'&mod=hamis', false],
]);

// ------------------------------------------------------------ Hibás vagy lejárt kérések

it('hibás vagy hiányzó kulccsal nem foglal', function (?string $key) {
    bsPrepare($this->day->control, '16:10');
    $before = Appointment::count();

    $this->post(route('booking.store'), array_filter(['submissionKey' => $key]))
        ->assertRedirect(route('booking.summary'))
        ->assertInertiaFlash('toast.message', 'Az összesítő közben megváltozott. Kérjük, ellenőrizze újra.');

    expect(Appointment::count())->toBe($before);
})->with([
    'hiányzó' => [null],
    'nem uuid' => ['nem-uuid'],
    'idegen uuid' => [(string) Str::uuid()],
]);

it('közben archivált szolgáltatásra vagy letiltott ágra magyar hibát ad, vizit és levél nélkül', function (Closure $disable) {
    $key = bsPrepare($this->day->control, '16:10');
    $before = Appointment::count();
    $disable($this->day->control);

    bsSubmit($key)
        ->assertRedirect(route('booking.summary'))
        ->assertInertiaFlash('toast.message', 'Ez a vizittípus most nem foglalható.');

    expect(Appointment::count())->toBe($before);
    Mail::assertNothingSent();
})->with([
    'archivált szolgáltatás' => [fn (Service $service) => $service->update(['archived_at' => now()])],
    'letiltott ág' => [fn (Service $service) => $service->category->update(['active' => false])],
]);

it('ha közben megváltozott a vizit hossza, az ütközésoldalra visz a 03 üzenetével', function () {
    $key = bsPrepare($this->day->control, '16:10');
    $before = Appointment::count();
    $this->day->control->update(['duration_min' => 20]);

    $list = route('booking.slots', ['szolgaltatas' => $this->day->control->id, 'munkatars' => $this->day->staffA->id, 'nap' => Atvetel03Day::DATE]);
    bsSubmit($key)
        ->assertRedirect($list)
        ->assertSessionHas('conflict', SlotUnavailable::serviceChanged()->getMessage());

    expect(Appointment::count())->toBe($before);
    $this->get($list)->assertInertia(fn (Assert $page) => $page->where('conflict', SlotUnavailable::serviceChanged()->getMessage()));
});

// ------------------------------------------------------------ Adatvédelem

it('más munkamenet nem látja az eredményt, a Result nem hordoz panaszt, a napló nevet és címet', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.json_encode($event->context, JSON_UNESCAPED_UNICODE);
    });

    bsSubmit(bsPrepare($this->day->control, '16:10'));

    $this->get(route('booking.result'))
        ->assertInertia(fn (Assert $page) => $page->where('appointment.details.note', null)->where('appointment.details.ownerName', null))
        ->assertDontSee(BS_COMPLAINT);

    expect($logged)->not->toBeEmpty()
        ->and(implode("\n", $logged))->not->toContain('Kitalált Kornélia')
        ->not->toContain('kitalalt.kornelia@example.test')
        ->not->toContain('Pöttyös');

    $this->flushSession();
    $this->get(route('booking.result'))->assertRedirect(route('home'));
});

it('a „Vissza a kezdőlapra” törli a vázlatot', function () {
    bsSubmit(bsPrepare($this->day->control, '16:10'));

    $this->get(route('booking.result', ['kezdolap' => 1]))->assertRedirect(route('home'));

    expect(session('booking.draft'))->toBeNull();
    $this->get(route('booking.result'))->assertRedirect(route('home'));
});

// ------------------------------------------------------------ Kéréskorlát

it('egy percen belül a 11. beküldés 429-et ad, magyar üzenettel', function () {
    for ($request = 1; $request <= 10; $request++) {
        $this->post(route('booking.store'))->assertRedirect(route('home'));
    }

    $this->post(route('booking.store'))
        ->assertTooManyRequests()
        ->assertSee('Túl sok kérés');
});
