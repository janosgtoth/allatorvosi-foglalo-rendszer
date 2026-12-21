<?php

use Illuminate\Support\Facades\Route;

/*
 * Előnézet: Sorszámkiadó tablet (06-as jegy).
 * Ezt a fájlt és a resources/js/pages/Sorszam/ mappát csak a 06-as jegy szerkeszti.
 * A routes/preview.php csoportjában töltődik be: URL-előtag /elonezet, névelőtag "preview.".
 * A Sorszam/Preview oldal a változathoz a resources/js/demo/waiting-room.ts kioskStates
 * fixture-jét adja a valódi Sorszam/Kiosk oldalnak; a kódkérés és a párosítás szimulált.
 * szunetel: az admin kézi szüneteltetése · zarva: a nyitvatartás szerinti automatikus zárás.
 */
$screens = [
    'alap' => 'ready',
    'kuldes' => 'issuing',
    'kod' => 'issued',
    'szunetel' => 'paused',
    'zarva' => 'closed',
    'nincs-kapcsolat' => 'offline',
    'nem-parositott' => 'unpaired',
    'parositas-hiba' => 'pairing-failed',
];

foreach ($screens as $screen => $variant) {
    Route::inertia("sorszam/{$screen}", 'Sorszam/Preview', ['variant' => $variant])
        ->name("sorszam.{$screen}");
}
