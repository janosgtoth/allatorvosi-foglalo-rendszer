<?php

namespace App\Domains\WaitingRoom;

/**
 * Az érkezés útja: e-mailes link, QR-űrlap („Van időpontom”) vagy a munkatárs a napi nézetből.
 */
enum ArrivalChannel: string
{
    case EmailLink = 'email_link';
    case Qr = 'qr';
    case Staff = 'staff';
}
