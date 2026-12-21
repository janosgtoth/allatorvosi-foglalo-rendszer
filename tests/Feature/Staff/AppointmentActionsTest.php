<?php

use App\Domains\Appointments\Actions\BookAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\BookingRequest;
use App\Domains\Catalog\Channel;
use App\Domains\Notifications\MailKind;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Notifications\OutboxStatus;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleLock;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Mail\BookingCancelled;
use App\Mail\BookingConfirmed;
use App\Mail\BookingRequestReceived;
use App\Mail\BookingRequestRejected;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

const VA_OWNER = 'Kitalált Kornélia';
const VA_PET = 'Pöttyös';
const VA_EMAIL = 'kitalalt.kornelia@example.test';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Mail::fake();
    $this->day = Atvetel03Day::create();
    $this->doctor = $this->day->staffA->user;
});

/** Kézi jóváhagyású online kérelem (Betegvizsgálat 16:00, A-nál) a valódi 03-as foglalással: átvételi levél megy. */
function vaRequest(): Appointment
{
    return app(BookAppointment::class)->handle(new BookingRequest(
        service: test()->day->examination,
        staff: test()->day->staffA,
        startsAt: CarbonImmutable::parse(Atvetel03Day::DATE.' 16:00', 'Europe/Budapest'),
        details: ['owner_name' => VA_OWNER, 'pet_name' => VA_PET, 'returning' => false, 'species' => 'dog', 'email' => VA_EMAIL],
        channel: Channel::Public,
        requestKey: (string) Str::uuid(),
    ));
}

/** Visszaigazolt Oltás (16:00–16:10, A-nál) a megadott állapotú jeggyel. */
function vaConfirmed(TicketStatus $ticketStatus = TicketStatus::Reserved, string $date = Atvetel03Day::DATE): Appointment
{
    $appointment = test()->day->book(test()->day->vaccination, $date.' 16:00');
    Ticket::factory()->reserved()->for($appointment)->create([
        'service_date' => $date,
        'status' => $ticketStatus,
        'arrived_at' => $ticketStatus === TicketStatus::Reserved ? null : now(),
    ]);

    return $appointment->refresh();
}

function vaPost(User $user, Appointment $appointment, string $action): TestResponse
{
    return test()->actingAs($user)->from(route('staff.day'))->post(route('staff.appointments.perform', [$appointment, $action]));
}

function vaAt(string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' '.$localTime, 'Europe/Budapest'));
}

function vaTicket(Appointment $appointment): Ticket
{
    return Ticket::where('appointment_id', $appointment->id)->sole();
}

/** Élő (még nem void vagy done) jegyek száma. */
function vaLiveTickets(Appointment $appointment): int
{
    return Ticket::where('appointment_id', $appointment->id)
        ->whereIn('status', [TicketStatus::Reserved, TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving])
        ->count();
}

function vaError(TestResponse $response, string $message): TestResponse
{
    return $response->assertRedirect(route('staff.day'))
        ->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', $message);
}

it('ATVETEL 04 · 2.: a kézi kérelem elfogadása után egy végleges levél megy kóddal és linkkel, az átvételiben nincs kód', function () {
    $request = vaRequest();

    vaPost($this->doctor, $request, 'elfogadas')
        ->assertRedirect(route('staff.day'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Elfogadva. A gazdi visszaigazoló e-mailt kap.')
        ->assertSessionHas('expandedAppointmentId', $request->id);

    $code = vaTicket($request)->code;
    expect($request->fresh()->status)->toBe(AppointmentStatus::Confirmed);
    Mail::assertSent(BookingRequestReceived::class, 1);
    Mail::assertSent(BookingRequestReceived::class, fn ($mail) => ! str_contains($mail->render(), 'Behívókód') && ! str_contains($mail->render(), '/erkezes/'));
    Mail::assertSent(BookingConfirmed::class, 1);
    Mail::assertSent(BookingConfirmed::class, fn ($mail) => $mail->hasTo(VA_EMAIL)
        && $mail->code === $code
        && $mail->arrivalUrl === ArrivalLink::url($request->fresh())
        && str_contains($mail->render(), 'Behívókód: '.$code));
});

it('ATVETEL 04 · 2.: elutasítás után nincs élő jegy, egy elutasító levél megy, és az elfogadás magyar hibát ad', function () {
    $request = vaRequest();

    vaPost($this->doctor, $request, 'elutasitas')->assertInertiaFlash('toast.message', 'Elutasítva.');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and(vaLiveTickets($request))->toBe(0);
    Mail::assertSent(BookingRequestRejected::class, 1);

    vaError(vaPost($this->doctor, $request, 'elfogadas'), 'Ezt a kérelmet már elbírálták.');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and(Ticket::where('appointment_id', $request->id)->count())->toBe(0);
    Mail::assertNotSent(BookingConfirmed::class);
});

it('ATVETEL 04 · 3.: leállt queue mellett elfogadott, majd lemondott vizitről csak a lemondó levél megy ki, a link érvénytelen', function () {
    config(['queue.default' => 'database']);
    $request = vaRequest();

    vaPost($this->doctor, $request, 'elfogadas')->assertInertiaFlash('toast.type', 'success');
    $arrivalUrl = ArrivalLink::url($request->fresh());
    vaPost($this->doctor, $request, 'lemondas')->assertInertiaFlash('toast.message', 'Lemondva.');

    Mail::assertNothingOutgoing();

    // A worker a memóriakorlátot az üres sor előtt nézi; a teljes tesztsor folyamata a 128 MB-ot túllépi.

    Artisan::call('queue:work', ['--stop-when-empty' => true, '--memory' => 4096]);

    Mail::assertNotSent(BookingConfirmed::class);
    Mail::assertSent(BookingCancelled::class, 1);
    expect(OutboxMail::firstWhere('kind', MailKind::Confirmation)->status)->toBe(OutboxStatus::Skipped)
        ->and(OutboxMail::firstWhere('kind', MailKind::Cancellation)->status)->toBe(OutboxStatus::Sent);

    $this->get($arrivalUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'invalid']));
});

it('ATVETEL 04 · 5.: az admin a távollévő másik orvos kérelmét is elbírálja, a munkatárs A 404-et kap', function (string $action, AppointmentStatus $status, string $mailable) {
    $staffB = $this->day->withSecondStaff('16:00');
    $request = $this->day->book($this->day->examination, Atvetel03Day::DATE.' 16:00', $staffB, pending: true);
    ScheduleBlock::factory()->leave()->create(['staff_id' => $staffB->id, 'starts_on' => '2027-01-11', 'ends_on' => Atvetel03Day::DATE]);

    vaPost($this->doctor, $request, $action)->assertNotFound();

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending);
    Mail::assertNothingOutgoing();

    vaPost(User::factory()->admin()->create(), $request, $action)->assertInertiaFlash('toast.type', 'success');

    expect($request->fresh()->status)->toBe($status);
    Mail::assertSent($mailable, 1);
})->with([
    'elfogadás' => ['elfogadas', AppointmentStatus::Confirmed, BookingConfirmed::class],
    'elutasítás' => ['elutasitas', AppointmentStatus::Rejected, BookingRequestRejected::class],
]);

it('az elbírálás zárlejáratánál saját magyar szöveget ad, és nem ír', function () {
    config([
        'clinic.booking.lock_timeout_ms' => 200,
        'database.connections.second' => config('database.connections.'.DB::getDefaultConnection()),
    ]);
    // Gyári kérelem: a vaRequest() foglalása a teszt tranzakciójában a közös zárat (shared) végig fogná.
    $request = $this->day->pendingRequest;
    // A második kapcsolat a rendelő közös zárját kizárólagosan fogja, így az elfogadás a zárra várva lejár (55P03).
    DB::connection('second')->beginTransaction();
    DB::connection('second')->statement("SET LOCAL lock_timeout = '2s'");
    DB::connection('second')->select('SELECT pg_advisory_xact_lock(?)', [ScheduleLock::CLINIC_KEY]);

    try {
        vaError(vaPost($this->doctor, $request, 'elfogadas'), 'A kérelmet most nem lehet elbírálni, mert közben foglalás történik. Próbálja újra!');
    } finally {
        DB::connection('second')->rollBack();
        DB::purge('second');
    }

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending)
        ->and(Ticket::count())->toBe(0);
    Mail::assertNotSent(BookingConfirmed::class);
});

it('a visszaigazolt vizit lemondása void-ra állítja a jegyet, új link-verziót ad és egy lemondó levelet küld', function () {
    $appointment = vaConfirmed();

    vaPost($this->doctor, $appointment, 'lemondas')->assertInertiaFlash('toast.message', 'Lemondva.');

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::Cancelled)
        ->credential_version->toBe($appointment->credential_version + 1)
        ->revision->toBe($appointment->revision + 1)
        ->and(vaTicket($appointment))->status->toBe(TicketStatus::Void)->void_reason->toBe('Lemondás');
    Mail::assertSent(BookingCancelled::class, 1);
});

it('a függő kérelem jegy nélkül is lemondható', function () {
    vaPost($this->doctor, $this->day->pendingRequest, 'lemondas')->assertInertiaFlash('toast.message', 'Lemondva.');

    expect($this->day->pendingRequest->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Ticket::count())->toBe(0);
    Mail::assertSent(BookingCancelled::class, 1);
});

it('a lezárt vizit nem mondható le', function () {
    $appointment = vaConfirmed();
    vaPost($this->doctor, $appointment, 'lemondas');

    vaError(vaPost($this->doctor, $appointment, 'lemondas'), 'Ez a vizit már nem mondható le.');

    Mail::assertSent(BookingCancelled::class, 1);
});

it('megérkezett gazdinál a lemondás és a „Nem jelent meg” magyar hibát ad, és nem ír', function (string $action) {
    $appointment = vaConfirmed(TicketStatus::Waiting);
    vaAt('17:00');

    vaError(vaPost($this->doctor, $appointment, $action), 'A gazdi már megérkezett. Előbb rendezze a jegyét a várólistán.');

    expect($appointment->fresh())
        ->status->toBe(AppointmentStatus::Confirmed)
        ->revision->toBe($appointment->revision)
        ->credential_version->toBe($appointment->credential_version)
        ->and(vaTicket($appointment)->status)->toBe(TicketStatus::Waiting);
    Mail::assertNothingOutgoing();
})->with(['lemondas', 'nem-jelent-meg']);

it('a „Nem jelent meg” a tervezett vég előtt hibát ad, utána rögzíti, a jegy void, levél nélkül (K11, K13)', function () {
    $appointment = vaConfirmed();
    vaAt('16:09');

    vaError(vaPost($this->doctor, $appointment, 'nem-jelent-meg'), 'A »Nem jelent meg« a vizit tervezett végétől rögzíthető.');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and(vaTicket($appointment)->status)->toBe(TicketStatus::Reserved);

    vaAt('16:10');
    vaPost($this->doctor, $appointment, 'nem-jelent-meg')->assertInertiaFlash('toast.message', 'Rögzítve: nem jelent meg.');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and(vaTicket($appointment))->status->toBe(TicketStatus::Void)->void_reason->toBe('Nem jelent meg')
        ->and(OutboxMail::count())->toBe(0);
    Mail::assertNothingOutgoing();
});

it('a munkatárs a vizit napján az ablakon kívül is érkeztet, az ismétlés ugyanazt a jegyet adja (K8)', function () {
    $appointment = vaConfirmed();
    vaAt('09:00');

    vaPost($this->doctor, $appointment, 'erkeztetes')->assertInertiaFlash('toast.message', 'Érkeztetve.');
    $ticket = vaTicket($appointment);
    vaPost($this->doctor, $appointment, 'erkeztetes')->assertInertiaFlash('toast.message', 'Érkeztetve.');

    expect($ticket)->status->toBe(TicketStatus::Waiting)
        ->and(vaTicket($appointment))->id->toBe($ticket->id)->arrived_at->toEqual($ticket->arrived_at);
});

it('más napon nem érkeztet', function () {
    $appointment = vaConfirmed();
    $this->travelTo(CarbonImmutable::parse('2027-01-12 16:00', 'Europe/Budapest'));

    vaError(vaPost($this->doctor, $appointment, 'erkeztetes'), 'Érkeztetni csak a vizit napján lehet.');

    expect(vaTicket($appointment)->status)->toBe(TicketStatus::Reserved);
});

it('e-mail nélküli kézi vizit elfogadása és lemondása után nincs outbox-sor és nincs levél', function () {
    $appointment = Appointment::factory()->for($this->day->staffA)->for($this->day->examination)->pending()->byStaff()
        ->at(Atvetel03Day::DATE.' 16:00')->create();
    BookingDetails::factory()->for($appointment)->create(['email' => null]);

    vaPost($this->doctor, $appointment, 'elfogadas')->assertInertiaFlash('toast.message', 'Elfogadva.');
    vaPost($this->doctor, $appointment, 'lemondas')->assertInertiaFlash('toast.message', 'Lemondva.');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(OutboxMail::count())->toBe(0);
    Mail::assertNothingOutgoing();
});

it('a vendéget a bejelentkezésre küldi, ismeretlen műveletre 404', function () {
    $request = $this->day->pendingRequest;

    $this->post(route('staff.appointments.perform', [$request, 'elfogadas']))->assertRedirect(route('login'));
    $this->actingAs($this->doctor)->post("/vizitek/{$request->public_id}/torles")->assertNotFound();

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending);
});

it('a naplóban és a toastban nincs gazdinév, kisállatnév és e-mail-cím', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.' '.json_encode($event->context, JSON_UNESCAPED_UNICODE);
    });
    $request = vaRequest();

    // Elfogadás, érkeztetés, majd a megérkezett gazdi lemondása (hibatoast); a munkamenet hordozza a toastokat.
    $sessions = [json_encode(vaPost($this->doctor, $request, 'elfogadas')->getSession()->all(), JSON_UNESCAPED_UNICODE)];
    vaAt('16:00');

    foreach (['erkeztetes', 'lemondas'] as $action) {
        $sessions[] = json_encode(vaPost($this->doctor, $request, $action)->getSession()->all(), JSON_UNESCAPED_UNICODE);
    }

    expect($logged)->toContain('appointment.action {"action":"elfogadas","appointment_id":'.$request->id.',"actor_user_id":'.$this->doctor->id.'}')
        ->and(implode(' ', [...$logged, ...$sessions]))->toContain('A gazdi már megérkezett.')->not->toContain(VA_OWNER)->not->toContain(VA_PET)->not->toContain(VA_EMAIL);
});
