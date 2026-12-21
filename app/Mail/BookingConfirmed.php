<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Végleges visszaigazolás behívókóddal és a „Megérkeztem” linkkel.
 * Az $arrivalUrl aláírt, visszavonható link; a megnyitása még nem jelez érkezést. A $cancelUrl a lemondási link (05).
 */
class BookingConfirmed extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public BookingMailData $booking,
        public string $code,
        public string $arrivalUrl,
        public ?string $cancelUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Visszaigazolt időpont: '.$this->booking->startsAtLabel());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-confirmed', text: 'mail.booking-confirmed-text');
    }
}
