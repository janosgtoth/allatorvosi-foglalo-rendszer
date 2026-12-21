<?php

namespace App\Domains\WaitingRoom\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * A várótermi kijelző állapota változhatott: a kijelző újra lekéri. Személyes adatot nem visz, csak a verziót.
 */
final class DisplayChanged implements ShouldBroadcastNow
{
    public function __construct(public readonly int $version) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('waiting-room.display');
    }

    public function broadcastAs(): string
    {
        return 'display.changed';
    }

    /**
     * @return array{version: int}
     */
    public function broadcastWith(): array
    {
        return ['version' => $this->version];
    }
}
