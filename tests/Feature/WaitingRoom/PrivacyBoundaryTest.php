<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Operations\Device;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Room;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Events\DisplayChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Http\Controllers\QrWalkInController;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * ATVETEL 05 · 5. pont, összesítve: a teljes folyamat (érkezés, kódkiadás, QR-kódkérés, behívás, ismétlés) után a
 * várótermi válaszokban, eseményekben és naplóban nincs személyes adat; a tabletek nem lépik át a profiljuk határát.
 */

uses(RefreshDatabase::class);

/** Egyedi, kitalált jelölők: ha bármelyik kiszivárog, a szövegkeresés megtalálja. */
const PRIVACY_MARKERS = [
    'owner' => 'Jelolo-Gazdinev-QX71',
    'pet' => 'Jelolo-Allatnev-QX72',
    'email' => 'jelolo-qx73@example.test',
    'note' => 'Jelolo-Foglalasi-Panasz-QX74',
    'qr' => 'Jelolo-QR-Panasz-QX75',
];

beforeEach(function () {
    // Szerda 10:00, nyitva 10–20; a vizit 10:05-kor, az érkezési ablakon belül.
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
    // Valódi aláíró broadcaster hamis kulcsokkal (mint a BroadcastAuthTest), hogy a /broadcasting/auth válasza is vizsgálható legyen.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    require base_path('routes/channels.php');
    Device::factory()->paired('kiosk-token')->create();
    Device::factory()->display()->paired('display-token')->create();
});

/** Tableten minden kérés új: az eszközguard ne emlékezzen az előző eszközre. */
function asDevice(?string $token): TestCase
{
    auth('device')->forgetUser();

    return test()->withServerVariables(['REMOTE_ADDR' => '192.168.10.20'])->withCredentials()->withCookie(Device::COOKIE, $token ?? '');
}

function channelAuth(string $channel, ?string $token): TestResponse
{
    return asDevice($token)->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-{$channel}"]);
}

it('a teljes folyamat után a várótermi válaszokban, eseményekben és naplóban nincs személyes adat', function () {
    Event::fake([QueueChanged::class, DisplayChanged::class]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $message) use (&$logged) {
        $logged[] = $message->message.' '.json_encode($message->context, JSON_UNESCAPED_UNICODE);
    });

    $user = User::factory()->staff()->create();
    $staff = Staff::factory()->for($user)->create(['default_room_id' => Room::factory()->create(['name' => '2. rendelő'])->id]);
    $appointment = Appointment::factory()->for($staff)->at('2027-01-13 10:05')->create();
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => PRIVACY_MARKERS['owner'],
        'pet_name' => PRIVACY_MARKERS['pet'],
        'email' => PRIVACY_MARKERS['email'],
        'optional_note' => PRIVACY_MARKERS['note'],
    ]);
    $appointmentTicket = app(TicketIssuer::class)->reserveForAppointment($appointment->refresh());
    $leaks = [];

    // Érkezés az e-mailes linkről.
    $this->post(ArrivalLink::url($appointment))->assertRedirect();
    expect($appointmentTicket->fresh()->status)->toBe(TicketStatus::Waiting);

    // Kódkiadás a sorszámkiadón és az állapota.
    $kioskIssue = asDevice('kiosk-token')->postJson(route('kiosk.tickets.store'), ['requestKey' => (string) Str::uuid()])->assertOk();
    $leaks['POST /sorszam'] = $kioskIssue->getContent();
    $leaks['GET /sorszam/allapot'] = asDevice('kiosk-token')->getJson(route('kiosk.state'))->assertOk()->getContent();

    // QR-kódkérés a telefonról (külső cím), és az eredményoldal propsai a saját sütivel.
    $qrPost = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post(route('arrival.walk-in.store'), [
        'complaint' => PRIVACY_MARKERS['qr'],
        'species' => 'cat',
        'submissionKey' => (string) Str::uuid(),
    ])->assertRedirect(route('arrival.walk-in'));
    $qrTicket = Ticket::where('source', TicketSource::Qr)->sole();
    $qrPage = $this->withCookie(QrWalkInController::COOKIE, $qrPost->getCookie(QrWalkInController::COOKIE)->getValue())
        ->get(route('arrival.walk-in'))->assertOk();
    expect($qrPage->inertiaProps('state.code'))->toBe($qrTicket->code);
    $leaks['QR-kódkérés eredménye'] = json_encode($qrPage->inertiaProps(), JSON_UNESCAPED_UNICODE);

    // Behívás és ismétlés a napi nézetről.
    $kioskTicket = Ticket::where('source', TicketSource::Kiosk)->sole();
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.20']);
    foreach ([[$appointmentTicket, 'behivas'], [$qrTicket, 'behivas'], [$kioskTicket, 'behivas'], [$appointmentTicket, 'ismetles']] as [$ticket, $action]) {
        $this->actingAs($user)->post(route('staff.tickets.perform', [$ticket, $action]))->assertSessionHasNoErrors();
    }

    $display = asDevice('display-token')->getJson(route('display.state'))->assertOk();
    expect($display->json('current.code'))->toBe($appointmentTicket->code);
    $leaks['GET /kijelzo/allapot'] = $display->getContent();
    $leaks['/broadcasting/auth (kijelző)'] = channelAuth('waiting-room.display', 'display-token')->assertOk()->getContent();
    $this->actingAs($user);
    $leaks['/broadcasting/auth (várólista)'] = channelAuth('waiting-room.queue', null)->assertOk()->getContent();

    $broadcasts = Event::dispatched(QueueChanged::class)->merge(Event::dispatched(DisplayChanged::class))
        ->map(fn (array $dispatch) => $dispatch[0]->broadcastWith());
    expect($broadcasts)->not->toBeEmpty()
        ->each(fn ($payload) => $payload->toHaveKeys(['version'])->toHaveCount(1));
    $leaks['broadcastWith()'] = $broadcasts->toJson();
    $leaks['napló'] = implode("\n", $logged);

    foreach ($leaks as $where => $content) {
        foreach (PRIVACY_MARKERS as $marker) {
            expect($content)->not->toContain($marker, "{$where}: {$marker}");
        }
    }
});

it('a sorszámkiadó nem olvas jegylistát, a kijelző nem ad ki jegyet és nem hív be', function () {
    $ticket = Ticket::factory()->waiting()->create()->refresh();

    asDevice('kiosk-token')->getJson(route('display.state'))->assertForbidden();
    asDevice('kiosk-token')->get(route('staff.day'))->assertRedirect(route('login'));
    channelAuth('waiting-room.queue', 'kiosk-token')->assertForbidden();
    channelAuth('waiting-room.display', 'kiosk-token')->assertForbidden();

    asDevice('display-token')->postJson(route('kiosk.tickets.store'), ['requestKey' => (string) Str::uuid()])->assertForbidden();
    asDevice('display-token')->post(route('staff.tickets.perform', [$ticket, 'behivas']))->assertRedirect(route('login'));

    expect(Ticket::count())->toBe(1)
        ->and($ticket->fresh())->status->toBe(TicketStatus::Waiting)->revision->toBe($ticket->revision);
});

it('a visszavont eszköz minden eszközvégponton 401-et, a csatornán 403-at kap', function () {
    Device::factory()->paired('revoked-kiosk')->revoked()->create();
    Device::factory()->display()->paired('revoked-display')->revoked()->create();

    foreach (['revoked-kiosk', 'revoked-display'] as $token) {
        asDevice($token)->getJson(route('kiosk.state'))->assertUnauthorized();
        asDevice($token)->postJson(route('kiosk.tickets.store'), ['requestKey' => (string) Str::uuid()])->assertUnauthorized();
        asDevice($token)->getJson(route('display.state'))->assertUnauthorized();
        channelAuth('waiting-room.display', $token)->assertForbidden();
        channelAuth('waiting-room.queue', $token)->assertForbidden();
    }

    expect(Ticket::count())->toBe(0);
});
