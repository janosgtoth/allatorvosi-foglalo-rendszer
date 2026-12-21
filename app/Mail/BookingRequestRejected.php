<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tájékoztatás az elutasított kérelemről; az időpont felszabadult. */
class BookingRequestRejected extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public BookingMailData $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Elutasított kérelem: '.$this->booking->startsAtLabel());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-request-rejected', text: 'mail.booking-request-rejected-text');
    }
}
