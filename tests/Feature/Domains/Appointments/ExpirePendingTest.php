<?php

use App\Domains\Appointments\Actions\ApproveAppointment;
use App\Domains\Appointments\Actions\ExpireAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Mail\BookingRequestExpired;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-12 10:00', 'Europe/Budapest'));
});

/** Függő kérelem 2027-01-13 16:00-ra, kitalált gazdival. */
function expiringRequest(?string $email = 'minta.marta@example.test'): Appointment
{
    $appointment = Appointment::factory()->pending()->at('2027-01-13 16:00')->create();
    BookingDetails::factory()->for($appointment)->create(['email' => $email]);

    return $appointment->refresh();
}

function expireAt(string $local): void
{
    test()->travelTo(CarbonImmutable::parse($local, 'Europe/Budapest'));
    test()->artisan('foglalo:expire-pending')->assertSuccessful();
}

it('a kezdés előtt 1 perccel a kérelem függő marad', function () {
    $request = expiringRequest();

    expireAt('2027-01-13 15:59');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending);
    Mail::assertNothingSent();
});

it('a kezdéskor lejár, pontosan egy levéllel; a második futás nem küld újat', function () {
    $request = expiringRequest();

    expireAt('2027-01-13 16:00');

    expect($request->fresh())->status->toBe(AppointmentStatus::Expired)->revision->toBe($request->revision + 1);
    Mail::assertSent(BookingRequestExpired::class, 1);

    expireAt('2027-01-13 16:01');

    Mail::assertSent(BookingRequestExpired::class, 1);
});

it('a futás előtt elfogadott kérelem nem jár le, és lejárati levél sem megy', function () {
    $request = expiringRequest();
    app(ApproveAppointment::class)->handle($request, User::factory()->admin()->create());

    expireAt('2027-01-13 16:00');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Confirmed);
    Mail::assertNotSent(BookingRequestExpired::class);
    // A futás közben elbírált (a lekérdezés után elfogadott) kérelem: a zárolt ellenőrzés kihagyja.
    expect(fn () => app(ExpireAppointment::class)->handle($request))->toThrow(ValidationException::class);
});

it('az e-mail nélküli kérelem levél nélkül jár le', function () {
    $request = expiringRequest(email: null);

    expireAt('2027-01-13 16:00');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Expired);
    Mail::assertNothingSent();
});

it('percenként, átfedés nélkül ütemezi', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => str_contains((string) $event->command, 'foglalo:expire-pending'));

    expect($events)->toHaveCount(1)
        ->and($events->first())
        ->expression->toBe('* * * * *')
        ->withoutOverlapping->toBeTrue();
});
