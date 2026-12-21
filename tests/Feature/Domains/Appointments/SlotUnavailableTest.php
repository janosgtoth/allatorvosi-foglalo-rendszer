<?php

use App\Domains\Appointments\Exceptions\SlotUnavailable;

test('a nevesített konstruktorok a spec magyar üzenetét adják', function (SlotUnavailable $exception, string $message) {
    expect($exception)->toBeInstanceOf(RuntimeException::class)
        ->and($exception->getMessage())->toBe($message);
})->with([
    'nincs a kínálatban' => [fn () => SlotUnavailable::notOffered(), 'Ez az időpont már nem foglalható. Kérjük, válasszon másikat!'],
    'no_staff_overlap' => [fn () => SlotUnavailable::taken(), 'Ezt az időpontot közben lefoglalták. Kérjük, válasszon másikat!'],
    'lejárt zár' => [fn () => SlotUnavailable::busy(), 'Az időpontot most nem sikerült lefoglalni, mert közben más módosítás történik. Kérjük, próbálja újra!'],
    'változott vizit' => [fn () => SlotUnavailable::serviceChanged(), 'A vizit adatai közben megváltoztak. Kérjük, válasszon újra időpontot!'],
    'újrahasznált kulcs' => [fn () => SlotUnavailable::keyReused(), 'Ezt a foglalást már elküldte más adatokkal. Kérjük, válasszon újra időpontot!'],
]);
