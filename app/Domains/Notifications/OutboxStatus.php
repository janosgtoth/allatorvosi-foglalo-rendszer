<?php

namespace App\Domains\Notifications;

/**
 * A kimenő levél állapota: a skipped elavult vagy címzett nélküli levél, a failed a végleg sikertelen.
 */
enum OutboxStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
