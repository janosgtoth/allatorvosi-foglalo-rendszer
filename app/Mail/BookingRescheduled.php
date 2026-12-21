<?php

namespace App\Mail;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Átfoglalás: a régi kód és link érvénytelen. Ha az új időpont visszaigazolt, új kódot és linket
 * kap ($code és $arrivalUrl); ha az új időpont jóváhagyásra vár, mindkettő null. A $cancelUrl az új lemondási link (05).
 */
class BookingRescheduled extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public BookingMailData $booking,
        public CarbonInterface $previousStartsAt,
        public ?string $code = null,
        public ?string $arrivalUrl = null,
        public ?string $cancelUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Új időpont: '.$this->booking->startsAtLabel());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-rescheduled', text: 'mail.booking-rescheduled-text');
    }
}
