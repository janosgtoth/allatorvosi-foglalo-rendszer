<?php

namespace App\Domains\WaitingRoom;

use App\Domains\WaitingRoom\Events\DisplayChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Élő jelzés a várólistának és a kijelzőnek, a véglegesítés után (tranzakción kívül azonnal).
 * A broadcaster hibája nem bukhatja el a műveletet: az 5 másodperces lekérdezés pótolja.
 */
final class WaitingRoomSignal
{
    public static function dispatch(): void
    {
        DB::afterCommit(function (): void {
            $version = now()->getTimestampMs();

            try {
                event(new QueueChanged($version));
                event(new DisplayChanged($version));
            } catch (Throwable $exception) {
                report($exception);
                Log::warning('waiting_room.signal_failed');
            }
        });
    }
}
