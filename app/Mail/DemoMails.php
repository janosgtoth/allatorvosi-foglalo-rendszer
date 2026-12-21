<?php

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;

/**
 * DEMÓ – kitalált adatok, kizárólag a levélelőnézethez (/elonezet/levelek) és a Mailpit-próbához.
 * A nevek és kódok a resources/js/demo/ forgatókönyvét követik (2027. január 13., szerda).
 */
final class DemoMails
{
    /**
     * @return array<string, Mailable> URL-részlet => levél
     */
    public static function all(): array
    {
        $at = fn (string $dateTime): CarbonImmutable => CarbonImmutable::parse($dateTime, config('clinic.timezone'));

        $bodri = new BookingMailData('Minta Márta', 'Bodri', 'Kontroll', $at('2027-01-13 16:00'), 30, 'dr. Minta Anna');
        $mogyoro = new BookingMailData('Próba Panna', 'Mogyoró', 'Betegvizsgálat', $at('2027-01-13 18:00'), 20, 'dr. Minta Anna');
        // Demó érkezési link: a valódi aláírt, visszavonható link a backenddel érkezik.
        $arrivalUrl = url('/elonezet/gazdi/erkezes');

        return [
            'kerelem-atvetel' => new BookingRequestReceived($mogyoro),
            'visszaigazolas' => new BookingConfirmed($bodri, 'K7M4', $arrivalUrl),
            'elutasitas' => new BookingRequestRejected($mogyoro),
            'lejart-kerelem' => new BookingRequestExpired($mogyoro),
            'lemondas' => new BookingCancelled($bodri),
            'atfoglalas' => new BookingRescheduled(
                new BookingMailData('Minta Márta', 'Bodri', 'Kontroll', $at('2027-01-15 9:30'), 30, 'dr. Minta Anna'),
                $bodri->startsAt,
                'M3W7',
                $arrivalUrl,
            ),
            'atfoglalas-jovahagyasra-var' => new BookingRescheduled(
                new BookingMailData('Próba Panna', 'Mogyoró', 'Betegvizsgálat', $at('2027-01-14 17:20'), 20, 'dr. Próba Péter'),
                $mogyoro->startsAt,
            ),
        ];
    }
}
