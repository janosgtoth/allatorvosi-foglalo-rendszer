<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Catalog\Service;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

// ATVETEL 03 HTTP-szinten, a 04 végpontjain át, a szakasz sorrendjében. A 4. pont (két kapcsolat) csak tartományszinten
// igazolható: tests/Feature/Domains/Appointments/BookingRaceTest.php.
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Mail::fake();
    $this->day = Atvetel03Day::create();
});

/** @return list<string> a gazdi időpontoldal vagy a legkorábbi oldal kezdései „staffId HH:MM” alakban, budapesti idővel */
function a3Starts(TestResponse $response, string $prop): array
{
    $starts = [];
    $response->assertOk()->assertInertia(function (Assert $page) use ($prop, &$starts) {
        $starts = array_map(
            fn (array $slot): string => $slot['staffId'].' '.CarbonImmutable::parse($slot['startsAt'])->setTimezone('Europe/Budapest')->format('H:i'),
            $page->toArray()['props'][$prop],
        );
    });

    return $starts;
}

/** @return list<string> a „Bárki” lista kezdései A-nál, 2027-01-13-ra */
function a3PublicStarts(Service $service): array
{
    $starts = a3Starts(test()->get(route('booking.slots', ['szolgaltatas' => $service->id, 'munkatars' => 'barki', 'nap' => Atvetel03Day::DATE])), 'slots');

    return array_map(fn (string $start): string => substr($start, strlen(test()->day->staffA->id.' ')), $starts);
}

/** Választás és adatlap a gazdi útján, majd beküldés; a 04/09 végpontjai. */
function a3Submit(Service $service, string $localTime): TestResponse
{
    test()->get(route('booking.details', [
        'szolgaltatas' => $service->id,
        'munkatars' => test()->day->staffA->id,
        'kezdes' => CarbonImmutable::parse(Atvetel03Day::DATE.' '.$localTime, 'Europe/Budapest')->toIso8601String(),
    ]))->assertRedirect(route('booking.details'));
    test()->post(route('booking.details.store'), [
        'ownerName' => 'Kitalált Kornélia', 'petName' => 'Pöttyös', 'returning' => false, 'species' => 'dog', 'email' => 'kitalalt.kornelia@example.test', 'note' => null,
    ])->assertRedirect(route('booking.summary'));

    return test()->post(route('booking.store'), ['submissionKey' => session('booking.draft.submissionKey')]);
}

function a3Perform(User $user, Appointment $appointment, string $action, array $body = []): TestResponse
{
    return test()->actingAs($user)->from(route('staff.day'))->post(route('staff.appointments.perform', [$appointment, $action]), $body);
}

describe('Táblázat', function () {
    it('a gazdi időpontoldal kezdései pontosan a táblázat szerintiek, a Kisműtét nem érhető el', function () {
        expect(a3PublicStarts($this->day->vaccination))->toBe(['16:00', '16:10', '16:20', '16:30', '18:20', '18:30', '18:40', '18:50'])
            ->and(a3PublicStarts($this->day->examination))->toBe(['16:00', '16:10', '16:20', '18:20', '18:30', '18:40'])
            ->and(a3PublicStarts($this->day->control))->toBe(['16:00', '16:10', '18:20', '18:30']);

        $this->get(route('booking.slots', ['szolgaltatas' => $this->day->surgery->id, 'munkatars' => 'barki', 'nap' => Atvetel03Day::DATE]))->assertNotFound();
        $this->get(route('booking.earliest.result', ['szolgaltatas' => $this->day->surgery->id]))->assertNotFound();
    });
});

describe('1. pont', function () {
    it('a Kontroll 16:10-re sikeres, és az eredményoldalra visz', function () {
        a3Submit($this->day->control, '16:10')->assertRedirect(route('booking.result'));

        expect(Appointment::whereKeyNot($this->day->pendingRequest->id)->sole())
            ->status->toBe(AppointmentStatus::Confirmed)
            ->starts_at->toEqual(CarbonImmutable::parse(Atvetel03Day::DATE.' 16:10', 'Europe/Budapest'));
    });

    it('a fel nem kínált 16:20 közvetlen beküldése az időpontlistára visz, megőrzött adatlappal, vizit nélkül', function () {
        a3Submit($this->day->control, '16:20')
            ->assertRedirect(route('booking.slots', ['szolgaltatas' => $this->day->control->id, 'munkatars' => $this->day->staffA->id, 'nap' => Atvetel03Day::DATE]))
            ->assertSessionHas('conflict', SlotUnavailable::notOffered()->getMessage());

        expect(Appointment::count())->toBe(1);

        $this->get(route('booking.slots', ['szolgaltatas' => $this->day->control->id, 'munkatars' => $this->day->staffA->id, 'nap' => Atvetel03Day::DATE]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('conflict', SlotUnavailable::notOffered()->getMessage())
                ->where('retainedDetails.ownerName', 'Kitalált Kornélia')
                ->where('retainedDetails.petName', 'Pöttyös'));
    });
});

describe('2. pont', function () {
    it('az elutasítás után az Oltás 18:00 és 18:10 azonnal megjelenik, az elfogadás magyar hibát ad', function () {
        $admin = User::factory()->admin()->create();
        $request = $this->day->pendingRequest;

        expect(a3PublicStarts($this->day->vaccination))->not->toContain('18:00');

        a3Perform($admin, $request, 'elutasitas')->assertInertiaFlash('toast.message', 'Elutasítva.');

        expect(a3PublicStarts($this->day->vaccination))->toBe(['16:00', '16:10', '16:20', '16:30', '18:00', '18:10', '18:20', '18:30', '18:40', '18:50']);

        a3Perform($admin, $request, 'elfogadas')
            ->assertInertiaFlash('toast.type', 'error')
            ->assertInertiaFlash('toast.message', 'Ezt a kérelmet már elbírálták.');

        expect($request->fresh()->status)->toBe(AppointmentStatus::Rejected)
            ->and(Ticket::where('appointment_id', $request->id)->exists())->toBeFalse();
    });
});

describe('3. pont', function () {
    it('a „Legkorábbi” oldalon B 15:50-e az első, holtversenyben mindkét munkatárs választható', function (string $windowB, array $expected) {
        $names = [$this->day->staffA->id => 'A', $this->day->withSecondStaff($windowB)->id => 'B'];
        $starts = a3Starts($this->get(route('booking.earliest.result', ['szolgaltatas' => $this->day->vaccination->id])), 'options');

        expect(array_map(fn (string $start): string => $names[(int) strtok($start, ' ')].substr($start, strpos($start, ' ')), $starts))->toBe($expected);
    })->with([
        'B 15:50-kor kezd' => ['15:50', ['B 15:50', 'A 16:00']],
        'holtverseny 16:00-kor' => ['16:00', ['A 16:00', 'B 16:00']],
    ]);
});

describe('5. pont', function () {
    it('sikertelen átfoglalás után a régi link él, sikeres után érvénytelen és nem érkeztet, az új link érkeztet', function () {
        $doctor = $this->day->staffA->user;
        $visit = $this->day->book($this->day->control, Atvetel03Day::DATE.' 16:00')->refresh();
        $oldTicket = app(TicketIssuer::class)->reserveForAppointment($visit);
        $oldUrl = ArrivalLink::url($visit);
        $this->day->book($this->day->vaccination, Atvetel03Day::DATE.' 11:00');

        a3Perform($doctor, $visit, 'atfoglalas', ['startsAt' => Atvetel03Day::DATE.'T11:00:00+01:00', 'staffId' => $visit->staff_id])
            ->assertInertiaFlash('toast.type', 'error')
            ->assertInertiaFlash('toast.message', SlotUnavailable::notOffered()->getMessage());

        $this->get($oldUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Gazdi/Arrival')->where('state.kind', 'too_early'));
        expect($oldTicket->fresh()->status)->toBe(TicketStatus::Reserved);

        a3Perform($doctor, $visit, 'atfoglalas', ['startsAt' => Atvetel03Day::DATE.'T11:30:00+01:00', 'staffId' => $visit->staff_id])
            ->assertInertiaFlash('toast.type', 'success');
        $newUrl = ArrivalLink::url($visit->fresh());

        // Az új kezdés érkezési ablakában: a régi link érvénytelen, a POST nem érkeztet, az új link igen.
        $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' 11:25', 'Europe/Budapest'));
        $this->get($oldUrl)->assertInertia(fn (Assert $page) => $page->where('state.kind', 'invalid'));
        $this->post($oldUrl);
        expect(Ticket::where('appointment_id', $visit->id)->whereNotNull('arrived_at')->exists())->toBeFalse();

        $this->post($newUrl)->assertRedirect($newUrl)->assertSessionHas('justArrived', true);
        expect(Ticket::where('appointment_id', $visit->id)->where('status', TicketStatus::Waiting)->sole()->code)->not->toBe($oldTicket->code);
    });
});
