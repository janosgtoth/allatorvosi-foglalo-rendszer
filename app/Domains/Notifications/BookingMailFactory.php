<?php

namespace App\Domains\Notifications;

use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\WaitingRoom\TicketStatus;
use App\Mail\BookingCancelled;
use App\Mail\BookingConfirmed;
use App\Mail\BookingMailData;
use App\Mail\BookingRequestExpired;
use App\Mail\BookingRequestReceived;
use App\Mail\BookingRequestRejected;
use App\Mail\BookingRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use LogicException;

/**
 * A kimenő sorból a meglévő foglalási levelet állítja elő. A panasz nem része a BookingMailData-nak, így levélbe sem kerül.
 */
final class BookingMailFactory
{
    public static function make(OutboxMail $mail): Mailable
    {
        $appointment = $mail->appointment()->with(['details', 'staff'])->firstOrFail();
        $data = new BookingMailData(
            (string) $appointment->details?->owner_name,
            (string) $appointment->details?->pet_name,
            $appointment->service_name,
            $appointment->starts_at,
            $appointment->duration_min,
            $appointment->staff->display_name,
        );

        // A visszaigazoló írás ugyanabban a tranzakcióban adja ki az élő jegyet (03, K12); hiánya hiba, nem csendes kihagyás.
        $code = fn (): string => $appointment->tickets()
            ->whereIn('status', [TicketStatus::Reserved, TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving])
            ->valueOrFail('code');

        return match ($mail->kind) {
            MailKind::RequestReceived => new BookingRequestReceived($data, ArrivalLink::cancelUrl($appointment)),
            MailKind::Confirmation => new BookingConfirmed($data, $code(), ArrivalLink::url($appointment), ArrivalLink::cancelUrl($appointment)),
            MailKind::Rejection => new BookingRequestRejected($data),
            MailKind::Expiry => new BookingRequestExpired($data),
            MailKind::Cancellation => new BookingCancelled($data),
            // E1: a függő átfoglalás függő marad, kód és link nélkül megy.
            MailKind::Reschedule => $appointment->status === AppointmentStatus::Confirmed
                ? new BookingRescheduled($data, self::previousStartsAt($mail), $code(), ArrivalLink::url($appointment), ArrivalLink::cancelUrl($appointment))
                : new BookingRescheduled($data, self::previousStartsAt($mail), cancelUrl: ArrivalLink::cancelUrl($appointment)),
        };
    }

    private static function previousStartsAt(OutboxMail $mail): CarbonImmutable
    {
        return CarbonImmutable::parse($mail->payload['previous_starts_at'] ?? throw new LogicException('Az átfoglaló levélből hiányzik a régi időpont.'));
    }
}
