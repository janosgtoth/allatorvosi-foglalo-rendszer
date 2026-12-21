<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Átvételi értesítés kézi jóváhagyású kérelemről. Szándékosan nincs benne behívókód és érkezési link
 * (KOVETELMENYEK 5.): ezeket csak a végleges visszaigazolás kapja.
 */
class BookingRequestReceived extends Mailable
{
    use Queueable, SerializesModels;

    /** A $cancelUrl a kérelem visszavonási linkje (demó-visszajelzés 05). */
    public function __construct(public BookingMailData $booking, public ?string $cancelUrl = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kérelmét megkaptuk: '.$this->booking->startsAtLabel());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-request-received', text: 'mail.booking-request-received-text');
    }
}
