<?php

namespace App\Console\Commands;

use App\Domains\WaitingRoom\CloseServiceDay;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Nap végi lezárás (ütemezve naponta 00:10-kor, routes/console.php). A naplóba csak darabszám és jegyazonosító kerül:
 * ez az adminjelzés, amíg az audit-napló felülete nem készül el.
 */
#[Signature('foglalo:varoterem-napzaras')]
#[Description('Az előző napokon nyitva maradt várótermi jegyek lezárása.')]
class CloseWaitingRoomDayCommand extends Command
{
    public function handle(CloseServiceDay $closer): int
    {
        $closed = $closer->run(CarbonImmutable::now());

        Log::info('waiting_room.day_closed', [
            'voided_count' => count($closed['voided']),
            'finished_count' => count($closed['finished']),
            'voided_ticket_ids' => $closed['voided'],
            'finished_ticket_ids' => $closed['finished'],
        ]);
        $this->info('Lezárva: '.count($closed['voided']).' érvénytelenített és '.count($closed['finished']).' ellátott jegy.');

        return self::SUCCESS;
    }
}
