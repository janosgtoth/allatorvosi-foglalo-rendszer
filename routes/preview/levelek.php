<?php

use App\Mail\DemoMails;
use Illuminate\Support\Facades\Route;

/*
 * Előnézet: a gazdinak küldött levelek HTML-változata kitalált demóadattal (10-es jegy).
 * Ezt a fájlt, az app/Mail/ és a resources/views/mail/ mappát csak a 10-es jegy szerkeszti.
 * Konvenció: név "preview.levelek.<levél>", URL "levelek/<levél>"; a levelek listája az App\Mail\DemoMails.
 */
foreach (array_keys(DemoMails::all()) as $slug) {
    Route::get("levelek/{$slug}", fn () => DemoMails::all()[$slug])->name("levelek.{$slug}");
}
