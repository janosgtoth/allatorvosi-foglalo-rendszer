<?php

namespace App\Domains\Notifications;

use App\Domains\Appointments\Events\AppointmentChanged;

/**
 * Szinkron hallgató: a vizitváltás tranzakciójában veszi fel a levelet a kimenőbe, és csak a véglegesítés után
 * indítja a küldést. Megszakadt tranzakcióból így sem sor, sem job nem marad.
 */
final class RecordBookingMail
{
    public function handle(AppointmentChanged $event): void
    {
        $kind = MailKind::forChange($event->change);
        $appointment = $event->appointment;

        // Kézi foglalás e-mail nélkül: nincs levél.
        if ($kind === null || blank($appointment->details()->value('email'))) {
            return;
        }

        $mail = OutboxMail::firstOrCreate([
            'appointment_id' => $appointment->id,
            'kind' => $kind,
            // Az adatbázisból: a frissen létrehozott modellben az alapértelmezett revision még nincs betöltve.
            'appointment_revision' => $appointment->newQuery()->whereKey($appointment->id)->value('revision'),
        ], [
            'payload' => $event->previousStartsAt ? ['previous_starts_at' => $event->previousStartsAt->toIso8601String()] : null,
        ]);

        if ($mail->wasRecentlyCreated) {
            SendOutboxMail::dispatch($mail->id)->afterCommit();
        }
    }
}
