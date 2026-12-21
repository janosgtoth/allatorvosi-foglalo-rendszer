<?php

use App\Domains\Appointments\Actions\RescheduleAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Events\DisplayChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

/**
 * Alaphelyzet: A-nál X (Kontroll 16:00–16:30) és Y (Oltás 18:30–18:40), mindkettő visszaigazolt, reserved jeggyel.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    $this->day = Atvetel03Day::create();
    $this->actor = User::factory()->staff()->create();
    $this->x = $this->day->book($this->day->control, Atvetel03Day::DATE.' 16:00');
    $this->y = $this->day->book($this->day->vaccination, Atvetel03Day::DATE.' 18:30');
    $this->xTicket = app(TicketIssuer::class)->reserveForAppointment($this->x);
    app(TicketIssuer::class)->reserveForAppointment($this->y);
});

/** Átfoglalás budapesti helyi időre; alapból ugyanannál a munkatársnál. */
function rsMove(Appointment $appointment, string $localStart, ?Staff $staff = null): Appointment
{
    return app(RescheduleAppointment::class)->handle(
        $appointment,
        CarbonImmutable::parse($localStart, 'Europe/Budapest'),
        $staff ?? $appointment->staff,
        test()->actor,
    );
}

/** @return array<string, mixed> a vizit és a jegyei összevethető állapota */
function rsSnapshot(Appointment $appointment): array
{
    $appointment = $appointment->fresh();

    return [
        ...$appointment->only(['staff_id', 'status', 'revision', 'credential_version']),
        'starts_at' => $appointment->starts_at->toIso8601String(),
        'ends_at' => $appointment->ends_at->toIso8601String(),
        'tickets' => $appointment->tickets()->orderBy('id')->get(['id', 'code', 'status', 'void_reason'])->toArray(),
    ];
}

describe('tartományi szabályok', function () {
    beforeEach(fn () => Event::fake([AppointmentChanged::class]));

    it('sikertelen átfoglaláskor a régi idő, a jegy és a hivatkozás megmarad', function (string $time) {
        $before = rsSnapshot($this->x);

        expect(fn () => rsMove($this->x, Atvetel03Day::DATE.' '.$time))->toThrow(SlotUnavailable::class);

        expect(rsSnapshot($this->x))->toBe($before)
            ->and($this->xTicket->fresh()->status)->toBe(TicketStatus::Reserved);
        Event::assertNotDispatched(AppointmentChanged::class);
    })->with([
        'ütközik Y-nal' => '18:30',
        'belelóg a szünetbe' => '16:30',
        'a belső sáv célja nem engedi' => '17:00',
    ]);

    it('sikeres átfoglaláskor új idő, új verzió, a régi jegy void és új kód jön', function () {
        $this->day->pendingRequest->update(['status' => AppointmentStatus::Rejected]);
        $before = $this->x->fresh();

        $moved = rsMove($this->x, Atvetel03Day::DATE.' 18:00');

        $x = $this->x->fresh();
        $newTicket = $x->tickets()->where('status', TicketStatus::Reserved)->sole();
        $oldTicket = $this->xTicket->fresh();
        expect($moved->id)->toBe($x->id)
            ->and($x->starts_at->toIso8601String())->toBe('2027-01-13T17:00:00+00:00')
            ->and($x->ends_at->toIso8601String())->toBe('2027-01-13T17:30:00+00:00')
            ->and($x->status)->toBe(AppointmentStatus::Confirmed)
            ->and($x->revision)->toBe($before->revision + 1)
            ->and($x->credential_version)->toBe($before->credential_version + 1)
            ->and($oldTicket->status)->toBe(TicketStatus::Void)
            ->and($oldTicket->void_reason)->toBe('Átfoglalás')
            ->and($newTicket->code)->not->toBe($oldTicket->code)
            ->and($newTicket->service_date->toDateString())->toBe(Atvetel03Day::DATE);
        Event::assertDispatchedTimes(AppointmentChanged::class, 1);
        Event::assertDispatched(AppointmentChanged::class, fn (AppointmentChanged $event) => $event->appointment->is($x)
            && $event->change === AppointmentChange::Rescheduled
            && $event->previousStartsAt?->equalTo(CarbonImmutable::parse(Atvetel03Day::DATE.' 16:00', 'Europe/Budapest')));
    });

    it('a saját régi ideje nem foglalt: átfedéssel önmagára is átfoglalható', function () {
        rsMove($this->x, Atvetel03Day::DATE.' 16:10');

        expect($this->x->fresh()->starts_at->setTimezone('Europe/Budapest')->format('H:i'))->toBe('16:10')
            ->and($this->x->fresh()->ends_at->setTimezone('Europe/Budapest')->format('H:i'))->toBe('16:40');
    });

    it('a személyzeti szabályok szerint munkaidőben online sáv nélkül és horizonton túl is átfoglal', function (string $localStart) {
        rsMove($this->x, $localStart);

        expect($this->x->fresh()->starts_at->equalTo(CarbonImmutable::parse($localStart, 'Europe/Budapest')))->toBeTrue();
    })->with([
        'munkaidő, online sáv nélkül' => Atvetel03Day::DATE.' 10:00',
        'másik nap' => '2027-01-14 16:00',
    ]);

    it('munkaidőn kívülre nem foglal át', function () {
        $before = rsSnapshot($this->x);

        expect(fn () => rsMove($this->x, Atvetel03Day::DATE.' 09:00'))->toThrow(SlotUnavailable::class)
            ->and(rsSnapshot($this->x))->toBe($before);
    });

    it('jogosult, dolgozó munkatársra átteszi a vizitet', function () {
        $staffB = $this->day->withSecondStaff('15:50');

        rsMove($this->x, Atvetel03Day::DATE.' 16:00', $staffB);

        expect($this->x->fresh()->staff_id)->toBe($staffB->id);
    });

    it('nem jogosult munkatársra nem teszi át, és semmi nem változik', function () {
        $staffC = Staff::factory()->create();
        foreach (range(1, 5) as $weekday) {
            ShiftRule::factory()->for($staffC)->create(['weekday' => $weekday]);
        }
        $before = rsSnapshot($this->x);

        expect(fn () => rsMove($this->x, Atvetel03Day::DATE.' 16:00', $staffC))->toThrow(ValidationException::class)
            ->and(rsSnapshot($this->x))->toBe($before);
        Event::assertNotDispatched(AppointmentChanged::class);
    });

    it('a függő kérelem függő marad, jegy nélkül, új hivatkozással', function () {
        $pending = $this->day->pendingRequest;
        $before = $pending->fresh();

        // 18:10–18:30: Y 18:30-kor kezdődik, így a 18:20-as cél vele ütközne.
        rsMove($pending, Atvetel03Day::DATE.' 18:10');

        $pending = $pending->fresh();
        expect($pending->status)->toBe(AppointmentStatus::Pending)
            ->and($pending->tickets()->count())->toBe(0)
            ->and($pending->credential_version)->toBe($before->credential_version + 1)
            ->and($pending->ends_at->setTimezone('Europe/Budapest')->format('H:i'))->toBe('18:30');
    });

    it('érkezett gazdinál nem foglal át', function (string $status) {
        Ticket::whereKey($this->xTicket->id)->update(['status' => $status, 'arrived_at' => now()->format('Y-m-d H:i:sP')]);
        $before = rsSnapshot($this->x);

        expect(fn () => rsMove($this->x, Atvetel03Day::DATE.' 16:10'))
            ->toThrow(ValidationException::class, 'A gazdi már megérkezett. Előbb rendezze a jegyét a várólistán.')
            ->and(rsSnapshot($this->x))->toBe($before);
        Event::assertNotDispatched(AppointmentChanged::class);
    })->with(['waiting', 'called', 'serving']);

    it('az archivált szolgáltatású vizitet ugyanannál a munkatársnál átfoglalja', function () {
        $this->day->control->update(['archived_at' => now()]);

        rsMove($this->x, Atvetel03Day::DATE.' 16:10');

        expect($this->x->fresh()->starts_at->setTimezone('Europe/Budapest')->format('H:i'))->toBe('16:10');
    });

    it('lezárt vizitet nem foglal át', function (AppointmentStatus $status) {
        $appointment = $status === AppointmentStatus::Rejected ? $this->day->pendingRequest : $this->x;
        $appointment->update(['status' => $status]);
        $before = rsSnapshot($appointment);

        expect(fn () => rsMove($appointment, Atvetel03Day::DATE.' 16:10'))
            ->toThrow(ValidationException::class, 'Ez a vizit már nem foglalható át.')
            ->and(rsSnapshot($appointment))->toBe($before);
        Event::assertNotDispatched(AppointmentChanged::class);
    })->with([
        'elutasított kérelem' => [AppointmentStatus::Rejected],
        'lemondott vizit' => [AppointmentStatus::Cancelled],
    ]);
});

describe('jelzés', function () {
    beforeEach(function () {
        Event::fake([QueueChanged::class, DisplayChanged::class]);
        Queue::fake();
    });

    it('sikeres átfoglaláskor egyszer jelez a várólistának', function () {
        rsMove($this->x, Atvetel03Day::DATE.' 16:10');

        Event::assertDispatchedTimes(QueueChanged::class, 1);
        Event::assertDispatchedTimes(DisplayChanged::class, 1);
    });

    it('sikertelen átfoglaláskor nem jelez', function () {
        expect(fn () => rsMove($this->x, Atvetel03Day::DATE.' 18:30'))->toThrow(SlotUnavailable::class);

        Event::assertNotDispatched(QueueChanged::class);
        Event::assertNotDispatched(DisplayChanged::class);
    });
});
