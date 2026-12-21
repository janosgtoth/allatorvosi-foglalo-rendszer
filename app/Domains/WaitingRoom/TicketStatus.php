<?php

namespace App\Domains\WaitingRoom;

/**
 * A jegy állapota. Értékek: a TS TicketStatus párja; a feliratok csak a TS TICKET_STATUS_LABELS-ben vannak.
 * A reserved (visszaigazolt foglalás jegye érkezés előtt) a TS-ben nem kap feliratot, mert nem jelenik meg a várólistán.
 */
enum TicketStatus: string
{
    case Reserved = 'reserved';
    case Waiting = 'waiting';
    case Called = 'called';
    case Serving = 'serving';
    case Done = 'done';
    case Void = 'void';
}
