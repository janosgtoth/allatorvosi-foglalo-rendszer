<?php

namespace App\Domains\WaitingRoom;

/**
 * Honnan jött a jegy. A QR-ról, időpont nélkül kért jegy értéke a TS-sel egyezően 'qr' (ADR-0001).
 */
enum TicketSource: string
{
    case Appointment = 'appointment';
    case Kiosk = 'kiosk';
    case Qr = 'qr';
}
