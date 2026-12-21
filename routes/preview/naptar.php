<?php

use Illuminate\Support\Facades\Route;

/*
 * Előnézet: Munkatársi napi nézet és várólista (04-es jegy).
 * Ezt a fájlt és a resources/js/pages/Naptar/ mappát csak a 04-es jegy szerkeszti.
 * A routes/preview.php csoportjában töltődik be: URL-előtag /elonezet, névelőtag "preview.".
 * Mind a Naptar/Preview csomagolót rendereli (a valódi oldal: Naptar/Day); a változat a propsban
 * jön, a demóadatot a resources/js/demo/ fixture-jei adják. A dátumváltó ?datum=ÉÉÉÉ-HH-NN
 * lekérdezést fűz az URL-hez, a csomagoló ebből választ napot.
 */
$variants = [
    'nap' => 'naptar',
    'reszletek' => 'naptar/reszletek',
    'elbiralas' => 'naptar/elbiralas',
    'kezi-foglalas' => 'naptar/kezi-foglalas',
    'belso-sav' => 'naptar/belso-sav',
    'ellatas' => 'naptar/ellatas',
    'ervenytelenites' => 'naptar/ervenytelenites',
    'ujracsatlakozas' => 'naptar/ujracsatlakozas',
    'nincs-kapcsolat' => 'naptar/nincs-kapcsolat',
    'ures' => 'naptar/ures',
];

foreach ($variants as $variant => $uri) {
    Route::inertia($uri, 'Naptar/Preview', ['variant' => $variant])->name("naptar.{$variant}");
}
