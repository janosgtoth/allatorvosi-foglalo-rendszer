<?php

use Illuminate\Support\Facades\Route;

/*
 * Előnézet: Behívókijelző (07-as jegy).
 * Ezt a fájlt és a resources/js/pages/Kijelzo/ mappát csak a 07-as jegy szerkeszti.
 * A routes/preview.php csoportjában töltődik be: URL-előtag /elonezet, névelőtag "preview.".
 * Konvenció: név "preview.kijelzo.<képernyő>", URL "kijelzo/<képernyő>"; a változat a propsban,
 * a demóadatot a resources/js/demo/ fixture-jei adják (Kijelzo/Preview).
 */
$variants = [
    'aktiv', 'ures', 'celallomas-nelkul', 'ujracsatlakozas', 'kapcsolathiba',
    // Nem párosított tablet a párosítókód mezőjével; a hibás vagy lejárt kód állapota.
    'nem-parositott', 'parositas-hiba',
];

foreach ($variants as $variant) {
    Route::inertia("kijelzo/{$variant}", 'Kijelzo/Preview', ['variant' => $variant])
        ->name("kijelzo.{$variant}");
}

// ATVETEL 05: A–E hívása, C ismétlése és a tízperces lejárat gyorsított demóidővel.
// Mélylink: ?lepes=0–6&perc=N (pl. ?lepes=6&perc=6: B már lejárt).
Route::inertia('kijelzo/sorozat', 'Kijelzo/Sequence')->name('kijelzo.sorozat');
