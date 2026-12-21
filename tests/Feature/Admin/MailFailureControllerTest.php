<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Notifications\OutboxStatus;
use App\Domains\WaitingRoom\Ticket;
use App\Mail\BookingConfirmed;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

uses(RefreshDatabase::class);

const MF_EMAIL = 'minta.marta@example.test';

/** Visszaigazolt vizit élő jeggyel, kitalált gazdival és panasszal. */
function mfAppointment(): Appointment
{
    $appointment = Appointment::factory()->at('2027-01-13 16:00')->create(['status' => AppointmentStatus::Confirmed]);
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Minta Márta',
        'pet_name' => 'Bodri',
        'email' => MF_EMAIL,
        'optional_note' => 'Titkos panasz: sántít.',
    ]);
    Ticket::factory()->reserved()->for($appointment)->create();

    return $appointment->refresh();
}

function mfFailed(): OutboxMail
{
    return OutboxMail::factory()->failed()->for(mfAppointment())->create();
}

it('a sorba állított levél végleges hibája megjelenik az admin felületén, cím nélküli hibaszöveggel', function () {
    Mail::extend('broken', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('550 Mailbox unavailable: <'.$message->getEnvelope()->getRecipients()[0]->getAddress().'>');
        }

        public function __toString(): string
        {
            return 'broken://';
        }
    });
    config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken', 'queue.default' => 'database']);
    $appointment = mfAppointment();

    DB::transaction(function () use ($appointment) {
        $appointment->forceFill(['revision' => $appointment->revision + 1])->save();
        event(new AppointmentChanged($appointment, AppointmentChange::Confirmed));
    });

    // A visszalépés (backoff) percekben mérhető, ezért a próbálkozások között előre lépünk az időben.
    foreach (range(1, 8) as $attempt) {
        // A worker a memóriakorlátot az üres sor előtt nézi; a teljes tesztsor folyamata a 128 MB-ot túllépi.
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--memory' => 4096]);
        $this->travel(3)->hours();
    }

    expect(DB::table('jobs')->count())->toBe(0);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.mail-failures.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/MailFailures')
            ->has('failures', 1)
            ->where('failures.0.appointmentId', $appointment->id)
            ->where('failures.0.kind', 'confirmation')
            ->where('failures.0.recipient', MF_EMAIL)
            ->where('failures.0.attempts', 8)
            ->where('failures.0.lastError', '550 Mailbox unavailable: <[cím]>')
            ->has('failures.0.lastAttemptAt')
            ->where('health.oldestPendingAt', null)
            ->where('health.lastBackupAt', null));
});

it('az újraküldés működő mailerrel egyszer kiküldi a levelet, és a sor eltűnik a listáról', function () {
    Mail::fake();
    $mail = mfFailed();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.mail-failures.retry', $mail))
        ->assertRedirect(route('admin.mail-failures.index'))
        ->assertInertiaFlash('toast.message', 'Újraküldés sorba állítva.');

    Mail::assertSent(BookingConfirmed::class, 1);
    expect($mail->refresh())->status->toBe(OutboxStatus::Sent)->last_error->toBeNull();
    $this->actingAs($admin)->get(route('admin.mail-failures.index'))
        ->assertInertia(fn (Assert $page) => $page->has('failures', 0));

    // Már nem sikertelen sor nem küldhető újra.
    $this->actingAs($admin)->post(route('admin.mail-failures.retry', $mail))->assertSessionHasErrors('retry');
    Mail::assertSent(BookingConfirmed::class, 1);
});

it('a 15 percnél régebbi, job nélkül maradt függő levél listázódik és egyszer küldhető újra', function () {
    Mail::fake();
    $this->travelTo(now()->subMinutes(20));
    $stuck = OutboxMail::factory()->for(mfAppointment())->create();
    $retrying = OutboxMail::factory()->for(mfAppointment())->create(['attempts' => 1, 'last_attempt_at' => now()]);
    $this->travelBack();
    $fresh = OutboxMail::factory()->for(mfAppointment())->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.mail-failures.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('failures', 1)
            ->where('failures.0.id', $stuck->id)
            ->where('failures.0.attempts', 0)
            ->where('failures.0.lastError', 'A küldés nem indult el.')
            ->where('failures.0.lastAttemptAt', $stuck->created_at->toIso8601String()));

    foreach ([$fresh, $retrying] as $notResendable) {
        $this->actingAs($admin)->post(route('admin.mail-failures.retry', $notResendable))->assertSessionHasErrors('retry');
    }
    Mail::assertNothingOutgoing();

    $this->actingAs($admin)->post(route('admin.mail-failures.retry', $stuck))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.mail-failures.retry', $stuck))->assertSessionHasErrors('retry');

    Mail::assertSent(BookingConfirmed::class, 1);
    expect($stuck->refresh()->status)->toBe(OutboxStatus::Sent);
});

it('az elavult sor újraküldésekor nem megy levél, a sor kiesik', function () {
    Mail::fake();
    $mail = mfFailed();
    // Közben lemondták a vizitet.
    $mail->appointment->forceFill(['status' => AppointmentStatus::Cancelled, 'revision' => $mail->appointment_revision + 1])->save();

    $this->actingAs(User::factory()->admin()->create())->post(route('admin.mail-failures.retry', $mail))
        ->assertInertiaFlash('toast.message', 'Újraküldés sorba állítva.');

    Mail::assertNothingOutgoing();
    expect($mail->refresh())->status->toBe(OutboxStatus::Skipped);
});

it('a címjavítás érvénytelen címet nem fogad el, érvényes címre írja és oda küldi a levelet', function () {
    Mail::fake();
    $mail = mfFailed();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->patch(route('admin.mail-failures.update', $mail), ['recipient' => 'nem-cim'])
        ->assertSessionHasErrors(['recipient' => 'Az e-mail-cím nem érvényes e-mail-cím.']);
    expect($mail->refresh()->status)->toBe(OutboxStatus::Failed);

    $this->actingAs($admin)->patch(route('admin.mail-failures.update', $mail), ['recipient' => 'javitott.cim@example.test'])
        ->assertRedirect(route('admin.mail-failures.index'))
        ->assertSessionHasNoErrors();

    expect($mail->appointment->details->refresh()->email)->toBe('javitott.cim@example.test')
        ->and($mail->refresh()->status)->toBe(OutboxStatus::Sent);
    Mail::assertSent(BookingConfirmed::class, fn (BookingConfirmed $sent) => $sent->hasTo('javitott.cim@example.test'));
    Mail::assertSent(BookingConfirmed::class, 1);
});

it('anonimizált vizitnél a címjavítás hibát ad, és nem ír semmit', function () {
    Mail::fake();
    $mail = mfFailed();
    $mail->appointment->details->forceFill(['owner_name' => null, 'pet_name' => null, 'email' => null, 'anonymized_at' => now()])->save();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.mail-failures.index'))
        ->assertInertia(fn (Assert $page) => $page->where('failures.0.recipient', null));

    $this->actingAs($admin)->patch(route('admin.mail-failures.update', $mail), ['recipient' => 'javitott.cim@example.test'])
        ->assertSessionHasErrors(['recipient' => 'Ennek a vizitnek a személyes adatai már törölve vannak.']);

    expect($mail->appointment->details->refresh()->email)->toBeNull()
        ->and($mail->refresh()->status)->toBe(OutboxStatus::Failed);
    Mail::assertNothingOutgoing();
});

it('a munkatárs mindhárom végponton 403-at kap, a vendég a bejelentkezésre jut', function (string $method, string $route) {
    Mail::fake();
    $mail = mfFailed();

    $this->{$method}(route($route, $mail), ['recipient' => 'x@example.test'])->assertRedirect(route('login'));
    $this->actingAs(User::factory()->staff()->create())->{$method}(route($route, $mail), ['recipient' => 'x@example.test'])
        ->assertForbidden();

    expect($mail->refresh()->status)->toBe(OutboxStatus::Failed);
    Mail::assertNothingOutgoing();
})->with([
    'lista' => ['get', 'admin.mail-failures.index'],
    'újraküldés' => ['post', 'admin.mail-failures.retry'],
    'címjavítás' => ['patch', 'admin.mail-failures.update'],
]);

it('a propsokban nincs gazdinév, kisállatnév és panasz, csak a címzett e-mail-címe', function () {
    mfFailed();

    $props = $this->actingAs(User::factory()->admin()->create())->get(route('admin.mail-failures.index'))->viewData('page')['props'];
    $json = json_encode([$props['failures'], $props['health']], JSON_UNESCAPED_UNICODE);

    expect($json)->toContain(MF_EMAIL)
        ->not->toContain('Minta Márta')
        ->not->toContain('Bodri')
        ->not->toContain('Titkos panasz')
        ->and(array_keys($props['failures'][0]))->toBe(['id', 'appointmentId', 'recipient', 'kind', 'attempts', 'lastError', 'lastAttemptAt']);
});
