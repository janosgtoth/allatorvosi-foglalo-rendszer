<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\WaitingRoom\Events\DisplayChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\WaitingRoomSignal;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

it('visszagörgetett tranzakcióban nem jelez', function () {
    Event::fake([QueueChanged::class, DisplayChanged::class]);

    DB::beginTransaction();
    WaitingRoomSignal::dispatch();
    DB::rollBack();

    Event::assertNotDispatched(QueueChanged::class);
    Event::assertNotDispatched(DisplayChanged::class);
});

it('csak a véglegesítés után jelez, mindkét csatornán egyszer, a szerveridővel', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 16:00:00.250', 'Europe/Budapest'));
    Event::fake([QueueChanged::class, DisplayChanged::class]);

    DB::transaction(function () {
        WaitingRoomSignal::dispatch();
        Event::assertNotDispatched(QueueChanged::class);
    });

    $version = now()->getTimestampMs();
    Event::assertDispatchedTimes(QueueChanged::class, 1);
    Event::assertDispatchedTimes(DisplayChanged::class, 1);
    Event::assertDispatched(QueueChanged::class, fn (QueueChanged $event) => $event->version === $version);
    Event::assertDispatched(DisplayChanged::class, fn (DisplayChanged $event) => $event->version === $version);
});

it('tranzakción kívül azonnal jelez', function () {
    Event::fake([QueueChanged::class, DisplayChanged::class]);

    WaitingRoomSignal::dispatch();

    Event::assertDispatchedTimes(QueueChanged::class, 1);
    Event::assertDispatchedTimes(DisplayChanged::class, 1);
});

it('az esemény csak a verziót viszi, a privát várótermi csatornán', function () {
    $queue = new QueueChanged(1);
    $display = new DisplayChanged(1);

    expect(array_keys($queue->broadcastWith()))->toBe(['version'])
        ->and(array_keys($display->broadcastWith()))->toBe(['version'])
        ->and($queue->broadcastOn()->name)->toBe('private-waiting-room.queue')
        ->and($display->broadcastOn()->name)->toBe('private-waiting-room.display')
        ->and($queue->broadcastAs())->toBe('queue.changed')
        ->and($display->broadcastAs())->toBe('display.changed');
});

it('a broadcaster hibája nem bukja el a műveletet, csak figyelmeztetést naplóz', function () {
    Broadcast::extend('failing', fn () => new class extends Broadcaster
    {
        public function auth($request): mixed
        {
            return null;
        }

        public function validAuthenticationResponse($request, $result): mixed
        {
            return null;
        }

        /**
         * @param  array<int, mixed>  $channels
         * @param  array<string, mixed>  $payload
         */
        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new RuntimeException('A Reverb nem érhető el.');
        }
    });
    config(['broadcasting.default' => 'failing', 'broadcasting.connections.failing' => ['driver' => 'failing']]);
    Log::spy();

    WaitingRoomSignal::dispatch();

    Log::shouldHaveReceived('warning')->once()->with('waiting_room.signal_failed');
});

it('a vizitváltás a véglegesítés után jelez a várólistának', function () {
    $appointment = Appointment::factory()->create();
    Event::fake([QueueChanged::class, DisplayChanged::class]);

    DB::transaction(fn () => event(new AppointmentChanged($appointment, AppointmentChange::Arrived)));

    Event::assertDispatchedTimes(QueueChanged::class, 1);
});

it('a visszagörgetett vizitváltás nem jelez', function () {
    $appointment = Appointment::factory()->create();
    Event::fake([QueueChanged::class, DisplayChanged::class]);

    DB::beginTransaction();
    event(new AppointmentChanged($appointment, AppointmentChange::Arrived));
    DB::rollBack();

    Event::assertNotDispatched(QueueChanged::class);
});
