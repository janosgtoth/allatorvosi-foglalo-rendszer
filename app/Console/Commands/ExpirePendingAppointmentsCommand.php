<?php

namespace App\Console\Commands;

use App\Domains\Appointments\Actions\ExpireAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A kezdésükig el nem bírált kérelmek lejárata (ütemezve percenként, routes/console.php). Kérelmenként külön tranzakció;
 * a közben elbírált kérelem kimarad. A naplóba csak a darabszám kerül.
 */
#[Signature('foglalo:expire-pending')]
#[Description('A kezdésükig el nem bírált függő kérelmek lejárttá tétele, értesítéssel.')]
class ExpirePendingAppointmentsCommand extends Command
{
    public function handle(ExpireAppointment $expire): int
    {
        $expired = 0;

        $due = Appointment::query()
            ->where('status', AppointmentStatus::Pending)
            ->where('starts_at', '<=', now())
            ->get();

        foreach ($due as $appointment) {
            try {
                $expire->handle($appointment);
                $expired++;
            } catch (ValidationException) {
                // Közben elbírálták: nem hiba.
            }
        }

        $message = "Lejárt: {$expired} függő kérelem.";

        if ($expired > 0) {
            Log::info($message);
        }

        $this->info($message);

        return self::SUCCESS;
    }
}
