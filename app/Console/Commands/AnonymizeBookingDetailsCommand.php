<?php

namespace App\Console\Commands;

use App\Domains\Appointments\AnonymizeBookingDetails;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Éjszakai anonimizálás (ütemezve naponta 02:00-kor, routes/console.php). A naplóba csak a darabszám kerül.
 */
#[Signature('foglalo:anonymize')]
#[Description('A lezárt és a már lezajlott foglalások gazdinevének, kisállatnevének és e-mail-címének törlése.')]
class AnonymizeBookingDetailsCommand extends Command
{
    public function handle(AnonymizeBookingDetails $anonymizer): int
    {
        $message = "Anonimizálva: {$anonymizer->run(CarbonImmutable::now())} foglalás.";

        Log::info($message);
        $this->info($message);

        return self::SUCCESS;
    }
}
