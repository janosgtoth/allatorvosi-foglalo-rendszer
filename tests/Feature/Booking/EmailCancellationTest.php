<?php

use App\Domains\Appointments\Actions\BookAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingRequest;
use App\Domains\Catalog\Channel;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketStatus;
use App\Http\Middleware\EnsureInternalNetwork;
use App\Mail\BookingCancelled;
use App\Mail\BookingRequestReceived;
use App\Mail\BookingRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

/*
 * E-mailes lemondás és kérelem-visszavonás (demó-visszajelzés 05). A vizit: 2027-01-13 16:00, visszaigazolt, foglalt jeggyel.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Mail::fake();
    $this->day = Atvetel03Day::create();
    $this->visit = $this->day->book($this->day->control, Atvetel03Day::DATE.' 16:00')->refresh();
    $this->ticket = app(TicketIssuer::class)->reserveForAppointment($this->visit);
});

/** @return array<string, mixed> */
function ecSnapshot(Appointment $appointment): array
{
    $appointment = $appointment->fresh();

    return [
        ...$appointment->only(['status', 'revision', 'credential_version', 'updated_at']),
        'tickets' => $appointment->tickets()->orderBy('id')->get(['id', 'status', 'revision'])->toArray(),
    ];
}

function ecKind(string $url): string
{
    $kind = null;
    test()->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$kind) {
        $kind = $page->toArray()['props']['state']['kind'];
    });

    return $kind;
}

it('a link megnyitása nem módosít, és csak a gazdi oldalához kellő adatot adja', function () {
    $before = ecSnapshot($this->visit);
    $details = $this->visit->details;

    $response = $this->get(ArrivalLink::cancelUrl($this->visit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Gazdi/Cancel')
            ->where('state.kind', 'ready')
            ->where('state.pending', false)
            ->where('state.appointment', fn ($visit) => $visit->keys()->sort()->values()->all() === ['details', 'durationMin', 'endsAt', 'serviceName', 'startsAt'])
            ->where('state.appointment.details', ['petName' => $details->pet_name])
            ->where('staff', ['displayName' => $this->visit->staff->display_name])
            ->where('submitUrl', str_replace(url('/'), '', ArrivalLink::cancelUrl($this->visit))));

    expect(ecSnapshot($this->visit))->toEqual($before)
        ->and($response->getContent())->not->toContain($details->owner_name)->not->toContain($details->email);
    Mail::assertNothingOutgoing();
});

it('a „Lemondom” lemond, felszabadít, lemondó levelet küld, élőben jelez és naplóz; az ismételt küldés ugyanazt adja', function () {
    Event::fake([QueueChanged::class]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = [$event->message, $event->context];
    });
    $url = ArrivalLink::cancelUrl($this->visit);
    $path = str_replace(url('/'), '', $url);

    $this->post($url)->assertRedirect($path)->assertSessionHas('justCancelled', true);

    $visit = $this->visit->fresh();
    expect($visit->status)->toBe(AppointmentStatus::Cancelled)
        ->and($this->ticket->fresh())->status->toBe(TicketStatus::Void)->void_reason->toBe('Lemondás')
        ->and($logged)->toContain(['appointment.cancelled', ['appointment_id' => $visit->id, 'actor_user_id' => null, 'source' => 'owner_email_link']]);
    Mail::assertSent(BookingCancelled::class, fn (BookingCancelled $mail) => $mail->hasTo($visit->details->email));
    Event::assertDispatchedTimes(QueueChanged::class, 1);

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state.kind', 'cancelled')->where('justCancelled', true));

    $after = ecSnapshot($visit);
    $this->post($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state.kind', 'cancelled')->where('justCancelled', false));

    expect(ecSnapshot($visit))->toEqual($after);
    Mail::assertSent(BookingCancelled::class, 1);
    Event::assertDispatchedTimes(QueueChanged::class, 1);
});

it('a kezdésig lemondható, a kezdéstől nem', function (string $localTime, bool $cancels) {
    $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' '.$localTime, 'Europe/Budapest'));
    $url = ArrivalLink::cancelUrl($this->visit);

    expect(ecKind($url))->toBe($cancels ? 'ready' : 'started');
    $this->post($url);

    expect($this->visit->fresh()->status)->toBe($cancels ? AppointmentStatus::Cancelled : AppointmentStatus::Confirmed);
})->with([
    '15:59:59' => ['15:59:59', true],
    '16:00:00' => ['16:00:00', false],
]);

it('megérkezett gazdinál nem mond le, és nem ír', function () {
    $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' 15:55', 'Europe/Budapest'));
    $this->post(ArrivalLink::url($this->visit))->assertRedirect();
    $before = ecSnapshot($this->visit);

    $this->post(ArrivalLink::cancelUrl($this->visit))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'arrived']));

    expect(ecSnapshot($this->visit))->toEqual($before);
    Mail::assertNotSent(BookingCancelled::class);
});

it('a rendelő által lemondott vizitnél „lemondva”, második levél nélkül', function () {
    $url = ArrivalLink::cancelUrl($this->visit);
    $this->actingAs($this->day->staffA->user)->from(route('staff.day'))
        ->post(route('staff.appointments.perform', [$this->visit, 'lemondas']));
    auth()->logout();
    $before = ecSnapshot($this->visit);

    $this->post($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state.kind', 'cancelled'));

    expect(ecSnapshot($this->visit))->toEqual($before);
    Mail::assertSent(BookingCancelled::class, 1);
});

it('átfoglalás után a régi link érvénytelen, az átfoglaló levél új linket ad', function () {
    $oldUrl = ArrivalLink::cancelUrl($this->visit);

    $this->actingAs($this->day->staffA->user)->from(route('staff.day'))
        ->post(route('staff.appointments.perform', [$this->visit, 'atfoglalas']), [
            'startsAt' => Atvetel03Day::DATE.'T11:00:00+01:00',
            'staffId' => $this->visit->staff_id,
        ])->assertInertiaFlash('toast.type', 'success');
    auth()->logout();
    $visit = $this->visit->fresh();
    $newUrl = ArrivalLink::cancelUrl($visit);
    Mail::assertSent(BookingRescheduled::class, fn (BookingRescheduled $mail) => $mail->cancelUrl === $newUrl
        && str_contains($mail->render(), 'Időpont lemondása'));

    $this->post($oldUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'invalid'])->where('staff', null));
    expect($visit->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and(ecKind($newUrl))->toBe('ready');
});

it('a függő kérelem visszavonható: a kérelemlevél linkjével lemondott lesz, és lemondó levél megy', function () {
    $request = app(BookAppointment::class)->handle(new BookingRequest(
        service: $this->day->examination,
        staff: $this->day->staffA,
        startsAt: CarbonImmutable::parse(Atvetel03Day::DATE.' 18:20', 'Europe/Budapest'),
        details: ['owner_name' => 'Kitalált Kornélia', 'pet_name' => 'Pöttyös', 'returning' => false, 'species' => 'dog', 'email' => 'kornelia@example.test'],
        channel: Channel::Public,
        requestKey: (string) Str::uuid(),
    ));
    $url = ArrivalLink::cancelUrl($request->refresh());
    Mail::assertSent(BookingRequestReceived::class, fn (BookingRequestReceived $mail) => $mail->cancelUrl === $url
        && str_contains($mail->render(), 'Kérelem visszavonása'));

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state.kind', 'ready')->where('state.pending', true));
    $this->post($url)->assertRedirect();

    expect($request->fresh()->status)->toBe(AppointmentStatus::Cancelled);
    Mail::assertSent(BookingCancelled::class, fn (BookingCancelled $mail) => $mail->hasTo('kornelia@example.test'));
});

it('lejárt, elutasított vagy hibás linknél nem ír, és foglalási adatot nem ad ki', function (Closure $makeUrl, string $kind) {
    $url = $makeUrl($this->visit);
    $before = ecSnapshot($this->visit);

    $response = $this->post($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => $kind])->where('staff', null));

    expect(ecSnapshot($this->visit))->toEqual($before)
        ->and($response->getContent())->not->toContain($this->visit->details->pet_name);
})->with([
    'lejárt kérelem' => [function (Appointment $a) {
        $a->forceFill(['status' => AppointmentStatus::Expired])->save();

        return ArrivalLink::cancelUrl($a);
    }, 'expired'],
    'elutasított kérelem' => [function (Appointment $a) {
        $a->forceFill(['status' => AppointmentStatus::Rejected])->save();

        return ArrivalLink::cancelUrl($a);
    }, 'invalid'],
    'módosított aláírás' => [fn (Appointment $a) => preg_replace('/s=[0-9a-f]/', 's=x', ArrivalLink::cancelUrl($a)), 'invalid'],
    'az érkezési link aláírása' => [fn (Appointment $a) => str_replace('/erkezes/', '/lemondas/', ArrivalLink::url($a)), 'invalid'],
    'nem létező UUID' => [fn (Appointment $a) => str_replace($a->public_id, '00000000-0000-4000-8000-000000000000', ArrivalLink::cancelUrl($a)), 'invalid'],
]);

it('a nyilvános bejáraton elérhető, a belső útvonalak ott nem', function () {
    $public = fn () => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, '1');

    $public()->get(ArrivalLink::cancelUrl($this->visit))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state.kind', 'ready'));
    $public()->actingAs($this->day->staffA->user)->get(route('staff.day'))->assertNotFound();
});

it('nem UUID alakú azonosítóra 404', function () {
    $this->get('/lemondas/12345?v=1&s=abc')->assertNotFound();
    $this->post('/lemondas/12345?v=1&s=abc')->assertNotFound();
});
