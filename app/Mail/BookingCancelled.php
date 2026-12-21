<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Értesítés a lemondott időpontról; a behívókód és a „Megérkeztem” link visszavonva. */
class BookingCancelled extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public BookingMailData $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Lemondott időpont: '.$this->booking->startsAtLabel());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-cancelled', text: 'mail.booking-cancelled-text');
    }
}
