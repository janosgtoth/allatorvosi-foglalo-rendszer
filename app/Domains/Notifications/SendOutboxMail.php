<?php

namespace App\Domains\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Egy kimenő levél küldése. Csak az azonosítót hordozza, így a queue-ban nincs név és cím.
 * Elavult (a vizit azóta változott) vagy címzett nélküli levél nem megy ki, hanem skipped lesz.
 */
final class SendOutboxMail implements ShouldQueue
{
    use Queueable;

    /** 8 próbálkozás kb. 4 órán át (04 spec, K1). */
    public int $tries = 8;

    public function __construct(public int $outboxMailId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_map(fn (int $minutes): int => $minutes * 60, [1, 2, 5, 10, 30, 60, 120]);
    }

    public function handle(): void
    {
        try {
            DB::transaction(fn () => $this->send());
        } catch (Throwable $exception) {
            // A tranzakción kívül írjuk, különben a visszagörgetés elvinné a hibát.
            OutboxMail::whereKey($this->outboxMailId)->update([
                'attempts' => DB::raw('attempts + 1'),
                'last_attempt_at' => now(),
                'last_error' => self::redact($exception->getMessage()),
            ]);

            // Az eredeti kivétel (és előzménye) a címmel együtt kerülne a naplóba és a failed_jobs táblába.
            throw new RuntimeException(self::redact($exception->getMessage()));
        }
    }

    public function failed(?Throwable $exception): void
    {
        OutboxMail::whereKey($this->outboxMailId)->where('status', OutboxStatus::Pending)->update(['status' => OutboxStatus::Failed]);
    }

    /** Legfeljebb 500 karakter, e-mail-címek nélkül. */
    public static function redact(string $message): string
    {
        return mb_substr((string) preg_replace('/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/u', '[cím]', $message), 0, 500);
    }

    private function send(): void
    {
        $mail = OutboxMail::query()->lockForUpdate()->find($this->outboxMailId);

        if ($mail === null || $mail->status !== OutboxStatus::Pending) {
            return;
        }

        $appointment = $mail->appointment;
        $email = $appointment->details()->value('email');

        $skipReason = match (true) {
            $appointment->revision !== $mail->appointment_revision => 'Elavult: a vizit azóta változott.',
            blank($email) => 'Nincs címzett.',
            default => null,
        };

        if ($skipReason !== null) {
            $mail->update(['status' => OutboxStatus::Skipped, 'last_error' => $skipReason]);

            return;
        }

        Mail::to($email)->send(BookingMailFactory::make($mail));

        $mail->update(['status' => OutboxStatus::Sent, 'sent_at' => now()]);
    }
}
