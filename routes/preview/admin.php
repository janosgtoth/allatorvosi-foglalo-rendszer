<?php

use App\Domains\WaitingRoom\ArrivalQrCode;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Előnézet: Admin felület (05-ös jegy).
 * Ezt a fájlt és a resources/js/pages/Admin/ mappát csak a 05-ös jegy szerkeszti.
 * A routes/preview.php csoportjában töltődik be: URL-előtag /elonezet, névelőtag "preview.".
 * Konvenció: név "preview.admin.<képernyő>", URL "admin/<képernyő>"; a képernyő és a változat
 * a propsban megy, a demóadatot az Admin/Preview csomagoló oldal adja a @/demo fixture-jeiből.
 */
foreach ([
    'overview' => ['admin/osszesites', 'overview', null],
    'overview-week' => ['admin/osszesites/het', 'overview', 'het'],
    'overview-pending' => ['admin/osszesites/fuggo', 'overview', 'fuggo'],
    'services' => ['admin/szolgaltatasok', 'services', null],
    'services-edit' => ['admin/szolgaltatasok/szerkesztes', 'services', 'szerkesztes'],
    'services-error' => ['admin/szolgaltatasok/hiba', 'services', 'hiba'],
    'schedule' => ['admin/beosztas', 'schedule', null],
    'schedule-conflict' => ['admin/beosztas/utkozes', 'schedule', 'utkozes'],
    'devices' => ['admin/eszkozok', 'devices', null],
    'devices-revoke' => ['admin/eszkozok/visszavonas', 'devices', 'visszavonas'],
    'mail' => ['admin/levelhibak', 'mail', null],
    'mail-empty' => ['admin/levelhibak/ures', 'mail', 'ures'],
    'accounts' => ['admin/fiokok', 'accounts', null],
    'accounts-create' => ['admin/fiokok/uj', 'accounts', 'uj'],
    'audit' => ['admin/naplo', 'audit', null],
] as $name => [$uri, $screen, $variant]) {
    Route::inertia($uri, 'Admin/Preview', ['screen' => $screen, 'variant' => $variant])
        ->name("admin.{$name}");
}

/*
 * 09-es jegy: ajtómatrica (Admin › Eszközök, ADR-0001). A QR-SVG-t a szerver készíti.
 * A cím helyőrző: config('app.url') + /erkezes; a valódi nyilvános útvonal a backendben jön.
 */
Route::get('admin/eszkozok/qr-matrica', function () {
    $targetUrl = rtrim(config('app.url'), '/').'/erkezes';

    return Inertia::render('Admin/Sticker', [
        'qrSvg' => ArrivalQrCode::svg($targetUrl),
        'targetUrl' => $targetUrl,
    ]);
})->name('admin.qr-matrica');
