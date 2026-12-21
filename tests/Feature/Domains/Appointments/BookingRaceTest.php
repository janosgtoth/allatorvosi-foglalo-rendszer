<?php

use App\Domains\Appointments\Actions\BookAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingRequest;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ScheduleChange;
use App\Domains\Schedule\ScheduleConflictException;
use App\Domains\Schedule\ScheduleLock;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\Atvetel03Day;

// ATVETEL 03 · 4.: két valódi folyamat, két PostgreSQL-kapcsolat, közös rajtjel (runConcurrently). A RefreshDatabase
// tranzakcióját a gyerekek nem látnák, ezért DatabaseTruncation; a végén üres adatbázis (szerepkörökkel).
// RACE_REPORT=1 mellett forgatókönyvenként egy sor megy a stderr-re: a nyertesek eloszlása és a rajtkülönbség.
uses(DatabaseTruncation::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Event::fake([AppointmentChanged::class]);
    config(['database.connections.second' => config('database.connections.'.DB::getDefaultConnection())]);
    $this->day = Atvetel03Day::create();
    $this->spreads = [];
});

afterEach(function () {
    DB::connection('second')->rollBack();
    DB::purge('second');
    $this->truncateDatabaseTables();
});

/**
 * Párhuzamos feladat {ok, error, exception} eredménnyel, a rajtjel utáni időbélyeggel, a folyamat AppointmentChanged
 * eseményeinek számával, és azzal, hogy a foglalás belépett-e az írási tranzakcióba (SET LOCAL lock_timeout).
 *
 * @return Closure(): array{ok: bool, error: string|null, exception: string|null, value: int|null, startedAt: float, events: int, enteredTransaction: bool}
 */
function brTask(Closure $work): Closure
{
    return function () use ($work): array {
        $startedAt = microtime(true);
        DB::enableQueryLog();

        try {
            $result = ['ok' => true, 'error' => null, 'exception' => null, 'value' => $work()];
        } catch (SlotUnavailable|ScheduleConflictException|ValidationException $exception) {
            $result = ['ok' => false, 'error' => $exception->getMessage(), 'exception' => $exception::class, 'value' => null];
        }

        return [
            ...$result,
            'startedAt' => $startedAt,
            'events' => Event::dispatched(AppointmentChanged::class)->count(),
            'enteredTransaction' => collect(DB::getQueryLog())->contains(fn (array $query): bool => str_starts_with($query['query'], 'SET LOCAL lock_timeout')),
        ];
    };
}

/** Nyilvános foglalás az ATVETEL 03 napján, alapból A-nál és új kulccsal; az eredmény a vizit azonosítója. */
function brBooking(Service $service, string $localTime, ?Staff $staff = null, ?string $requestKey = null): Closure
{
    $request = new BookingRequest(
        service: $service,
        staff: $staff ?? test()->day->staffA,
        startsAt: CarbonImmutable::parse(Atvetel03Day::DATE.' '.$localTime, 'Europe/Budapest'),
        details: ['owner_name' => 'Kitalált Kornélia', 'pet_name' => 'Pöttyös', 'returning' => false, 'species' => 'dog', 'email' => 'kitalalt.kornelia@example.test'],
        channel: Channel::Public,
        requestKey: $requestKey ?? (string) Str::uuid(),
    );

    return brTask(fn (): int => app(BookAppointment::class)->handle($request)->id);
}

/**
 * Egyszerre indítja a feladatokat, és ellenőrzi, hogy a rajtjel után valóban együtt indultak.
 *
 * @return list<array{ok: bool, error: string|null, exception: string|null, value: int|null, startedAt: float, events: int, enteredTransaction: bool}>
 */
function brRace(Closure ...$tasks): array
{
    $results = runConcurrently(...$tasks);
    $starts = array_column($results, 'startedAt');
    test()->spreads = [...test()->spreads, max($starts) - min($starts)];
    expect(max($starts) - min($starts))->toBeLessThan(0.5);

    return $results;
}

/** @return list<string> a vesztes foglalás elfogadott üzenetei */
function brSlotMessages(): array
{
    return [SlotUnavailable::notOffered()->getMessage(), SlotUnavailable::taken()->getMessage()];
}

/** A versenyben született vizitek (a nap függő kérelme nélkül). */
function brNewAppointments(): int
{
    return Appointment::query()->whereKeyNot(test()->day->pendingRequest->id)->count();
}

/** A kör után a nap marad; a versenyben született jegyek, vizitek és a ScheduleChange-dzsel (created_by) felvett szünetek törlődnek. */
function brReset(): void
{
    Ticket::query()->delete();
    Appointment::query()->whereKeyNot(test()->day->pendingRequest->id)->delete();
    ScheduleBlock::query()->whereNotNull('created_by')->delete();
}

/** @param  list<string>  $winners */
function brReport(string $scenario, array $winners): void
{
    if (getenv('RACE_REPORT')) {
        fwrite(STDERR, sprintf("\n%s: %s; legnagyobb rajtkülönbség: %.1f ms\n", $scenario,
            json_encode(array_count_values($winners), JSON_UNESCAPED_UNICODE), max(test()->spreads) * 1000));
    }
}

it('két átfedő foglalás egyszerre ugyanannál a munkatársnál: pontosan egy sikerül', function () {
    $winners = [];

    foreach (range(1, 5) as $round) {
        $results = brRace(brBooking($this->day->control, '16:00'), brBooking($this->day->examination, '16:20'));
        $controlWon = $results[0]['ok'];
        [$winner, $loser] = $controlWon ? $results : array_reverse($results);

        expect($winner['ok'])->toBeTrue()
            ->and($loser['ok'])->toBeFalse()
            ->and($loser['exception'])->toBe(SlotUnavailable::class)
            ->and($loser['error'])->toBeIn(brSlotMessages())
            ->and(Appointment::query()->whereKeyNot($this->day->pendingRequest->id)->sole()->id)->toBe($winner['value'])
            ->and(Ticket::count())->toBe($controlWon ? 1 : 0);

        $winners[] = $controlWon ? 'Kontroll 16:00' : 'Betegvizsgálat 16:20';
        brReset();
    }

    brReport('Foglalás és foglalás', $winners);
});

it('foglalás és szünet egyszerre: pontosan az egyik marad meg', function () {
    $admin = User::factory()->admin()->create();
    $winners = [];

    // Az 1–5. kör teljesen egyszerre indul (a mérések szerint ilyenkor a szünet ér előbb a zárhoz). A 6–10. körben a szünet
    // megvárja, hogy a foglalás fogja A sorát (FOR UPDATE SKIP LOCKED nem kapja meg) vagy már mentett: így a foglalás
    // nyerő ága időzítéstől függetlenül lefut, és a szünet a foglalás zárára vár.
    foreach (range(1, 10) as $round) {
        $addBreak = brTask(function () use ($admin, $round): int {
            $deadline = microtime(true) + 10;

            while ($round > 5 && microtime(true) < $deadline && brNewAppointments() === 0
                && DB::transaction(fn (): bool => DB::table('staff')->where('id', $this->day->staffA->id)->lock('for update skip locked')->pluck('id')->isNotEmpty())) {
                usleep(1_000);
            }

            return app(ScheduleChange::class)->addBlock([
                'kind' => ScheduleBlockKind::Break, 'staff_id' => $this->day->staffA->id, 'starts_on' => Atvetel03Day::DATE, 'ends_on' => Atvetel03Day::DATE,
                'start_time' => '16:20', 'end_time' => '16:40', 'published_at' => now(),
            ], $admin)->id;
        });
        [$booking, $break] = brRace(brBooking($this->day->control, '16:00'), $addBreak);

        expect($booking['ok'])->not->toBe($break['ok'])
            ->and($round <= 5 || $booking['ok'])->toBeTrue();

        if ($booking['ok']) {
            expect(brNewAppointments())->toBe(1)
                ->and(ScheduleBlock::query()->whereNotNull('created_by')->exists())->toBeFalse()
                ->and($break['exception'] === ScheduleConflictException::class || $break['error'] === ScheduleChange::BUSY_MESSAGE)->toBeTrue();
        } else {
            expect(brNewAppointments())->toBe(0)
                ->and(ScheduleBlock::whereKey($break['value'])->exists())->toBeTrue()
                ->and($booking['exception'])->toBe(SlotUnavailable::class)
                ->and($booking['error'])->toBeIn(brSlotMessages());
        }

        $winners[] = ($round > 5 ? 'a foglalás zárol előbb, ' : 'egyszerre, ').($booking['ok'] ? 'foglalás' : 'szünet');
        brReset();
    }

    brReport('Foglalás és szünet', $winners);
});

it('két külön orvosnál egyszerre ugyanarra az időre: mindkét foglalás sikerül', function () {
    $staffB = $this->day->withSecondStaff('16:00', '19:00');

    foreach (range(1, 5) as $round) {
        $results = brRace(brBooking($this->day->control, '16:00'), brBooking($this->day->control, '16:00', $staffB));

        expect(array_column($results, 'error'))->toBe([null, null])
            ->and(Appointment::query()->whereKeyNot($this->day->pendingRequest->id)->pluck('staff_id')->all())
            ->toEqualCanonicalizing([$this->day->staffA->id, $staffB->id])
            ->and(Ticket::count())->toBe(2);

        brReset();
    }

    brReport('Két orvos', array_fill(0, 5, 'A és B'));
});

it('5 perces vizit: két azonos kezdésből egy sikerül, a szomszédos [) kezdés mindkettő', function () {
    $winners = [];

    foreach (range(1, 5) as $round) {
        $results = brRace(brBooking($this->day->medicinePurchase, '16:00'), brBooking($this->day->medicinePurchase, '16:00'));
        [$winner, $loser] = $results[0]['ok'] ? $results : array_reverse($results);

        expect($winner['ok'])->toBeTrue()
            ->and($loser['exception'])->toBe(SlotUnavailable::class)
            ->and($loser['error'])->toBeIn(brSlotMessages())
            ->and(brNewAppointments())->toBe(1);

        $winners[] = $results[0]['ok'] ? 'első feladat' : 'második feladat';
        brReset();

        $results = brRace(brBooking($this->day->medicinePurchase, '16:00'), brBooking($this->day->medicinePurchase, '16:05'));

        expect(array_column($results, 'error'))->toBe([null, null])
            ->and(brNewAppointments())->toBe(2);

        brReset();
    }

    brReport('5 perces vizit, azonos kezdés', $winners);
});

it('lejárt zár: a foglalás lock_timeout + 2 mp-en belül busy hibát kap, semmit nem ment, elengedés után sikerül', function () {
    $timeout = config('clinic.booking.lock_timeout_ms') / 1000;
    $default = DB::getDefaultConnection();

    foreach (range(1, 5) as $round) {
        // A második kapcsolat nyitott tranzakcióban tartja A zárát, pontosan a ScheduleLock::staff() útján.
        DB::setDefaultConnection('second');
        DB::beginTransaction();
        ScheduleLock::staff($this->day->staffA->id);
        DB::setDefaultConnection($default);

        $booking = brBooking($this->day->control, '16:00');
        $startedAt = microtime(true);
        $blocked = $booking();
        $waited = microtime(true) - $startedAt;
        DB::connection('second')->rollBack();

        expect($blocked['ok'])->toBeFalse()
            ->and($blocked['error'])->toBe(SlotUnavailable::busy()->getMessage())
            ->and($waited)->toBeGreaterThan($timeout - 0.1)->toBeLessThan($timeout + 2)
            ->and(brNewAppointments())->toBe(0)
            ->and(Ticket::count())->toBe(0);

        expect($booking()['ok'])->toBeTrue()
            ->and(brNewAppointments())->toBe(1);

        brReset();
    }
});

it('azonos beküldési kulcs és törzs két folyamatban egyszerre: ugyanaz a vizit, egy jegy, egy esemény', function () {
    $bothEnteredTransaction = 0;

    foreach (range(1, 5) as $round) {
        $submit = brBooking($this->day->control, '16:00', requestKey: (string) Str::uuid());
        $results = brRace($submit, $submit);

        expect(array_column($results, 'error'))->toBe([null, null])
            ->and($results[0]['value'])->toBe($results[1]['value'])
            ->and(Appointment::query()->whereKeyNot($this->day->pendingRequest->id)->sole()->id)->toBe($results[0]['value'])
            ->and(Ticket::count())->toBe(1)
            ->and(array_sum(array_column($results, 'events')))->toBe(1);

        // Mindkettő a tranzakcióig jutott: a vesztes a SlotUnavailable (vagy az egyedi index) után újraolvasva kapta a vizitet.
        $bothEnteredTransaction += (int) ($results[0]['enteredTransaction'] && $results[1]['enteredTransaction']);
        brReset();
    }

    expect($bothEnteredTransaction)->toBeGreaterThan(0);
    brReport('Azonos kulcs', ["mindkettő a tranzakcióban: {$bothEnteredTransaction}/5"]);
});
