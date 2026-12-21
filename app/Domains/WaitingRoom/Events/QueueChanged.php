<?php

namespace App\Domains\WaitingRoom\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * A személyzeti várólista változott: a kliens újra lekéri. Személyes adatot nem visz, csak a verziót.
 */
final class QueueChanged implements ShouldBroadcastNow
{
    public function __construct(public readonly int $version) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('waiting-room.queue');
    }

    public function broadcastAs(): string
    {
        return 'queue.changed';
    }

    /**
     * @return array{version: int}
     */
    public function broadcastWith(): array
    {
        return ['version' => $this->version];
    }
}
