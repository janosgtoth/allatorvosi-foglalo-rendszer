<?php

namespace App\Domains\Appointments\Actions\Concerns;

use App\Domains\Appointments\Exceptions\SlotUnavailable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * A foglalási írások közös tranzakciója: korlátos zárvárás (BOOKING_LOCK_TIMEOUT_MS), és a végső védelem hibáinak
 * fordítása. A no_staff_overlap (23P01) és a lejárt zár (55P03) SlotUnavailable lesz, minden más változatlanul megy tovább.
 */
trait RunsBookingTransaction
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     *
     * @throws SlotUnavailable
     * @throws QueryException minden más adatbázishiba, például a request_key egyedi indexe
     */
    private function bookingTransaction(Closure $write): mixed
    {
        try {
            return DB::transaction(function () use ($write): mixed {
                DB::statement('SET LOCAL lock_timeout = '.(int) config('clinic.booking.lock_timeout_ms'));

                return $write();
            });
        } catch (QueryException $exception) {
            throw match (true) {
                $exception->getCode() === '23P01' && str_contains($exception->getMessage(), 'no_staff_overlap') => SlotUnavailable::taken($exception),
                $exception->getCode() === '55P03' => SlotUnavailable::busy($exception),
                default => $exception,
            };
        }
    }
}
