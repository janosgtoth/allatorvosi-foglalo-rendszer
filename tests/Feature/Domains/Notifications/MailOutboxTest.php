<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Notifications\BookingMailFactory;
use App\Domains\Notifications\MailKind;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Notifications\OutboxStatus;
use App\Domains\Notifications\SendOutboxMail;
use App\Domains\Staff\StaffInvitation;
use App\Domains\WaitingRoom\Ticket;
use App\Mail\BookingCancelled;
use App\Mail\BookingConfirmed;
use App\Mail\BookingRequestExpired;
use App\Mail\BookingRequestReceived;
use App\Mail\BookingRequestRejected;
use App\Mail\BookingRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

uses(RefreshDatabase::class);

const MO_EMAIL = 'minta.marta@example.test';
const MO_COMPLAINT = 'Titkos panasz: sántít a bal hátsó lábán.';

/** Visszaigazolt vizit kitalált gazdival és panasszal; az e-mail null is lehet (kézi foglalás). */
function moAppointment(?string $email = MO_EMAIL, AppointmentStatus $status = AppointmentStatus::Confirmed): Appointment
{
    $appointment = Appointment::factory()->at('2027-01-13 16:00')->create(['status' => $status]);
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Minta Márta',
        'pet_name' => 'Bodri',
        'email' => $email,
        'optional_note' => MO_COMPLAINT,
    ]);

    return $appointment->refresh();
}

/** Vizitváltás a közös szabály szerint: tranzakció, revision + 1, esemény. */
function moChange(Appointment $appointment, AppointmentChange $change, array $attributes = [], ?CarbonImmutable $previousStartsAt = null): void
{
    DB::transaction(function () use ($appointment, $change, $attributes, $previousStartsAt) {
        $appointment->forceFill($attributes + ['revision' => $appointment->revision + 1])->save();
        event(new AppointmentChanged($appointment, $change, $previousStartsAt));
    });
}

function moUseDatabaseQueue(): void
{
    config(['queue.default' => 'database']);
}

it('a vizitváltás a megfelelő levelet küldi a gazdinak', function (AppointmentChange $change, MailKind $kind, string $mailable) {
    Mail::fake();
    $appointment = moAppointment();
    $ticket = Ticket::factory()->reserved()->for($appointment)->create();

    moChange($appointment, $change, previousStartsAt: CarbonImmutable::parse('2027-01-12 09:00', 'Europe/Budapest'));

    Mail::assertSent($mailable, 1);
    Mail::assertSent($mailable, fn ($mail) => $mail->hasTo(MO_EMAIL) && (! property_exists($mail, 'code') || $mail->code === $ticket->code));
    expect(OutboxMail::sole())
        ->kind->toBe($kind)
        ->status->toBe(OutboxStatus::Sent)
        ->sent_at->not->toBeNull()
        ->appointment_revision->toBe($appointment->revision);
})->with([
    'átvétel' => [AppointmentChange::Requested, MailKind::RequestReceived, BookingRequestReceived::class],
    'visszaigazolás' => [AppointmentChange::Confirmed, MailKind::Confirmation, BookingConfirmed::class],
    'elutasítás' => [AppointmentChange::Rejected, MailKind::Rejection, BookingRequestRejected::class],
    'lejárat' => [AppointmentChange::Expired, MailKind::Expiry, BookingRequestExpired::class],
    'lemondás' => [AppointmentChange::Cancelled, MailKind::Cancellation, BookingCancelled::class],
    'átfoglalás' => [AppointmentChange::Rescheduled, MailKind::Reschedule, BookingRescheduled::class],
]);

it('az érkezés, a „Nem jelent meg” és az ellátás vége nem ír levelet', function (AppointmentChange $change) {
    Mail::fake();

    moChange(moAppointment(), $change);

    expect(OutboxMail::count())->toBe(0);
    Mail::assertNothingOutgoing();
})->with([AppointmentChange::Arrived, AppointmentChange::NoShow, AppointmentChange::Completed]);

it('e-mail nélküli kézi foglalásnál nincs sor és nincs levél', function () {
    Mail::fake();

    moChange(moAppointment(email: null), AppointmentChange::Confirmed);

    expect(OutboxMail::count())->toBe(0);
    Mail::assertNothingOutgoing();
});

it('a függő vizit átfoglaló levele kód és link nélkül megy', function () {
    $appointment = moAppointment(status: AppointmentStatus::Pending);
    $mail = OutboxMail::factory()->for($appointment)->create([
        'kind' => MailKind::Reschedule,
        'payload' => ['previous_starts_at' => '2027-01-12T09:00:00+01:00'],
    ]);

    expect(BookingMailFactory::make($mail))
        ->toBeInstanceOf(BookingRescheduled::class)
        ->code->toBeNull()
        ->arrivalUrl->toBeNull();
});

it('megszakadt tranzakció után nincs outbox-sor, nincs job és nincs levél (ATVETEL 04 · 3.)', function (string $queue) {
    Mail::fake();
    // A sync queue azt is igazolja, hogy a job nem a tranzakción belül fut (afterCommit).
    config(['queue.default' => $queue]);
    $appointment = moAppointment();
    Ticket::factory()->reserved()->for($appointment)->create();

    expect(fn () => DB::transaction(function () use ($appointment) {
        event(new AppointmentChanged($appointment, AppointmentChange::Confirmed));
        throw new RuntimeException('A foglalás írása megszakadt.');
    }))->toThrow(RuntimeException::class);

    expect(OutboxMail::count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
    Mail::assertNothingOutgoing();
})->with(['database', 'sync']);

it('leállt queue után az elavult visszaigazolás kiesik, a lemondás egyszer megy ki (ATVETEL 04 · 3.)', function () {
    Mail::fake();
    moUseDatabaseQueue();
    $appointment = moAppointment();
    Ticket::factory()->reserved()->for($appointment)->create();

    moChange($appointment, AppointmentChange::Confirmed);
    moChange($appointment, AppointmentChange::Cancelled, ['status' => AppointmentStatus::Cancelled]);

    $payloads = DB::table('jobs')->pluck('payload');
    expect($payloads)->toHaveCount(2)
        ->and($payloads->implode(''))->not->toContain(MO_EMAIL)->not->toContain('Minta')->not->toContain('Bodri');

    // A worker a memóriakorlátot az üres sor előtt nézi; a teljes tesztsor folyamata a 128 MB-ot túllépi.

    Artisan::call('queue:work', ['--stop-when-empty' => true, '--memory' => 4096]);

    Mail::assertNotSent(BookingConfirmed::class);
    Mail::assertSent(BookingCancelled::class, 1);
    expect(OutboxMail::firstWhere('kind', MailKind::Confirmation))
        ->status->toBe(OutboxStatus::Skipped)
        ->last_error->toBe('Elavult: a vizit azóta változott.')
        ->and(OutboxMail::firstWhere('kind', MailKind::Cancellation)->status)->toBe(OutboxStatus::Sent)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('ugyanaz az esemény kétszer és a job kétszeri futása is egy sort és egy levelet ad', function () {
    Mail::fake();
    $appointment = moAppointment();
    Ticket::factory()->reserved()->for($appointment)->create();

    moChange($appointment, AppointmentChange::Confirmed);
    event(new AppointmentChanged($appointment, AppointmentChange::Confirmed));
    (new SendOutboxMail(OutboxMail::sole()->id))->handle();

    expect(OutboxMail::count())->toBe(1);
    Mail::assertSent(BookingConfirmed::class, 1);
});

it('hibázó küldésnél minden próbálkozás növeli a számlálót, a hibában nincs cím, a végső bukás után failed', function () {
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
    config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
    $mail = OutboxMail::factory()->for(moAppointment())->create(['kind' => MailKind::Cancellation]);
    $job = new SendOutboxMail($mail->id);

    foreach ([1, 2, 3] as $attempt) {
        expect(fn () => $job->handle())->toThrow(RuntimeException::class, '550 Mailbox unavailable: <[cím]>');
        expect($mail->refresh())
            ->attempts->toBe($attempt)
            ->status->toBe(OutboxStatus::Pending)
            ->last_attempt_at->not->toBeNull()
            ->last_error->toBe('550 Mailbox unavailable: <[cím]>');
    }

    $job->failed(new TransportException('550'));

    expect($mail->refresh()->status)->toBe(OutboxStatus::Failed)
        ->and($job->tries)->toBe(8)
        ->and($job->backoff())->toBe([60, 120, 300, 600, 1800, 3600, 7200]);
});

it('a végleg sikertelen levél címe sem a naplóba, sem a failed_jobs táblába nem kerül', function () {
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
    config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
    moUseDatabaseQueue();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$logged) {
        $logged[] = $log->message.' '.($log->context['exception'] ?? '');
    });
    SendOutboxMail::dispatch(OutboxMail::factory()->for(moAppointment())->create(['kind' => MailKind::Cancellation])->id);

    foreach (range(1, 8) as $attempt) {
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--memory' => 4096]);
        $this->travel(3)->hours();
    }

    $failedJob = (string) DB::table('failed_jobs')->value('exception');
    expect($failedJob)->toContain('550 Mailbox unavailable: <[cím]>')->not->toContain(MO_EMAIL)
        ->and($logged)->toHaveCount(8)
        ->and(implode("\n", $logged))->toContain('[cím]')->not->toContain(MO_EMAIL);
});

it('az anonimizált vizit függő levele küldéskor címzett nélkül kiesik', function () {
    Mail::fake();
    $appointment = moAppointment();
    $mail = OutboxMail::factory()->for($appointment)->create(['kind' => MailKind::Cancellation]);
    $appointment->details->update(['owner_name' => null, 'pet_name' => null, 'email' => null]);

    (new SendOutboxMail($mail->id))->handle();

    expect($mail->refresh())
        ->status->toBe(OutboxStatus::Skipped)
        ->last_error->toBe('Nincs címzett.');
    Mail::assertNothingOutgoing();
});

it('a visszaigazolásban benne van a kód és az érkezési link, a panasz egyik levélben sincs benne', function () {
    $appointment = moAppointment();
    $ticket = Ticket::factory()->reserved()->for($appointment)->create();

    $confirmation = BookingMailFactory::make(OutboxMail::factory()->for($appointment)->create());
    $confirmation->assertSeeInHtml($ticket->code)
        ->assertSeeInText($ticket->code)
        ->assertSeeInHtml('/erkezes/'.$appointment->public_id)
        ->assertSeeInText('/erkezes/'.$appointment->public_id);

    foreach (MailKind::cases() as $kind) {
        BookingMailFactory::make(OutboxMail::factory()->for($appointment)->create([
            'kind' => $kind,
            'appointment_revision' => $appointment->revision + 1,
            'payload' => ['previous_starts_at' => '2027-01-12T09:00:00+01:00'],
        ]))->assertDontSeeInHtml('Titkos panasz')->assertDontSeeInText('Titkos panasz');
    }
});

it('a munkatársi meghívó a queue-n, a véglegesítés után megy', function () {
    expect(new StaffInvitation('token'))->toBeInstanceOf(ShouldQueueAfterCommit::class);
});
