<?php

namespace App\Domains\Appointments;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Éjszakai anonimizálás (felhasználói döntés, PROGRESS „Adatmegőrzés”): a gazdi neve, a kisállat neve és az e-mail-cím
 * törlődik, a faj, a visszatérés és a panasz marad. A vizit sora (revision, updated_at) nem változik, esemény nem megy.
 *
 * Az anonimizálási nap a lezárt (lemondott, elutasított, lejárt) foglalásnál a lezárás helyi napja (updated_at: a lezárt
 * vizit nem változik tovább), a visszaigazolt, ellátott és meg nem jelent foglalásnál a vizit helyi napja. Függő soha.
 */
final class AnonymizeBookingDetails
{
    /**
     * Anonimizálja azokat a foglalásokat, amelyek anonimizálási napja a $now helyi napja előtt van. Ismételhető: a második futás 0.
     */
    public function run(CarbonImmutable $now): int
    {
        // UTC-ben kötjük: az updated_at időzóna nélküli UTC, a starts_at timestamptz (a kapcsolat UTC-s).
        $startOfToday = $now->setTimezone(config('clinic.timezone'))->startOfDay()->utc();

        return BookingDetails::query()
            ->whereNull('anonymized_at')
            ->whereHas('appointment', fn (Builder $appointment) => $appointment
                ->where(fn (Builder $closed) => $closed
                    ->whereIn('status', [AppointmentStatus::Cancelled, AppointmentStatus::Rejected, AppointmentStatus::Expired])
                    ->where('updated_at', '<', $startOfToday))
                ->orWhere(fn (Builder $visited) => $visited
                    ->whereIn('status', [AppointmentStatus::Confirmed, AppointmentStatus::Completed, AppointmentStatus::NoShow])
                    ->where('starts_at', '<', $startOfToday)))
            ->update(['owner_name' => null, 'pet_name' => null, 'email' => null, 'anonymized_at' => $now]);
    }
}
