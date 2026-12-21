<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Előnézet: Gazdi felület (mobil foglalás és érkezés) (03-as jegy).
 * Ezt a fájlt és a resources/js/pages/Gazdi/ mappát csak a 03-as jegy szerkeszti.
 * A routes/preview.php csoportjában töltődik be: URL-előtag /elonezet, névelőtag "preview.".
 * Konvenció: név "preview.gazdi.<képernyő>", URL "gazdi/<képernyő>". Minden képernyő a
 * Gazdi/Preview csomagolót kapja; a `screen` props választja ki a valódi oldalt és a változatot,
 * a propsokat a resources/js/pages/Gazdi/demo.ts adja a resources/js/demo/ fixture-jeiből.
 * URL-részlet => képernyő:
 */
$screens = [
    '' => 'home',
    'tipus' => 'by-service',
    'tipus-munkatars' => 'by-service-staff',
    'munkatars' => 'by-staff',
    'munkatars-szolgaltatas' => 'by-staff-services',
    'legkorabbi' => 'earliest',
    'legkorabbi-talalat' => 'earliest-result',
    'legkorabbi-holtverseny' => 'earliest-tie',
    'idopont' => 'slots',
    'idopont-10-perc' => 'slots-short',
    'idopont-ures' => 'slots-empty',
    'utkozes' => 'conflict',
    'utkozes-valtozott-hossz' => 'conflict-changed',
    'adatok' => 'details',
    'adatok-uj-allat' => 'details-new',
    'adatok-hibak' => 'details-errors',
    'osszesites' => 'summary',
    'osszesites-automatikus' => 'summary-auto',
    'osszesites-kuldes' => 'summary-sending',
    'eredmeny-kerelem' => 'result-pending',
    'eredmeny-visszaigazolva' => 'result-confirmed',
    'erkezes' => 'arrival',
    'erkezes-korai' => 'arrival-early',
    'erkezes-sikeres' => 'arrival-done',
    'erkezes-mar-jelezte' => 'arrival-already',
    'erkezes-lejart' => 'arrival-expired',
    'erkezes-ervenytelen' => 'arrival-invalid',
];

foreach ($screens as $slug => $screen) {
    Route::inertia(rtrim("gazdi/{$slug}", '/'), 'Gazdi/Preview', ['screen' => $screen])
        ->name("gazdi.{$screen}");
}

// A demó űrlapjai semmit nem mentenek, csak a következő előnézeti képernyőre irányítanak.
Route::post('gazdi/adatok', fn (Request $request) => to_route('preview.gazdi.summary', $request->query()))
    ->name('gazdi.details.store');
Route::post('gazdi/osszesites', fn (Request $request) => to_route(
    $request->query('eredmeny') === 'kerelem' ? 'preview.gazdi.result-pending' : 'preview.gazdi.result-confirmed',
))->name('gazdi.summary.store');
Route::post('gazdi/erkezes', fn () => to_route('preview.gazdi.arrival-done'))
    ->name('gazdi.arrival.store');

/*
 * 09-es jegy: QR-kódos érkezés és kódkérés a gazdi telefonján (ADR-0001).
 * Ezek az útvonalak közvetlenül a valódi oldalt kapják; a kitalált demóadatot itt adjuk át,
 * ugyanabban a propsformában, ahogy a későbbi vezérlő. Demónap: 2027. január 13., szerda;
 * Bodri (K7M4) vizitje 16:00-kor kezdődik, érkezést 15:30-tól jelezhet.
 */

// 05/13: a várakozási becslés rögzített állapotai (a valódi oldal 30 másodpercenként kérdezi, az előnézet nem).
$waitStatuses = [
    'qr-arrival-estimate-none-ahead' => ['status' => 'waiting', 'ahead' => 0, 'expected' => 'kb. 15–25 perc'],
    'qr-walk-in-estimate' => ['status' => 'waiting', 'ahead' => 3, 'expected' => 'kb. 10–20 perc'],
    'qr-walk-in-estimate-soon' => ['status' => 'waiting', 'ahead' => 1, 'expected' => 'néhány percen belül'],
    'qr-walk-in-estimate-called' => ['status' => 'called'],
];

Route::inertia('gazdi/qr', 'Gazdi/QrEntry', [
    'arrivalHref' => '/elonezet/gazdi/qr-erkezes',
    'walkInHref' => '/elonezet/gazdi/qr-kod',
])->name('gazdi.qr-entry');

foreach ([
    'qr-arrival' => ['qr-erkezes', ['kind' => 'form', 'mismatch' => false]],
    'qr-arrival-mismatch' => ['qr-erkezes-hibas', ['kind' => 'form', 'mismatch' => true]],
    'qr-arrival-early' => ['qr-erkezes-korai', ['kind' => 'too_early', 'opensAt' => '2027-01-13T15:50:00+01:00']],
    'qr-arrival-unavailable' => ['qr-erkezes-nem-mai', ['kind' => 'unavailable']],
    'qr-arrival-limited' => ['qr-erkezes-korlat', ['kind' => 'rate_limited', 'retryAt' => '2027-01-13T15:57:00+01:00']],
    'qr-arrival-done' => ['qr-erkezes-sikeres', ['kind' => 'arrived', 'code' => 'K7M4', 'arrivedAt' => '2027-01-13T15:42:00+01:00', 'justArrived' => true]],
    'qr-arrival-already' => ['qr-erkezes-mar-jelezte', ['kind' => 'arrived', 'code' => 'K7M4', 'arrivedAt' => '2027-01-13T15:42:00+01:00', 'justArrived' => false]],
    'qr-arrival-offline' => ['qr-erkezes-nincs-kapcsolat', ['kind' => 'form', 'mismatch' => false]],
    'qr-arrival-estimate-none-ahead' => ['qr-erkezes-nincs-elotte', ['kind' => 'arrived', 'code' => 'K7M4', 'arrivedAt' => '2027-01-13T15:42:00+01:00', 'justArrived' => false]],
] as $name => [$slug, $state]) {
    Route::inertia("gazdi/{$slug}", 'Gazdi/QrArrival', [
        'state' => $state,
        'formUrl' => '/elonezet/gazdi/qr-erkezes',
        'entryHref' => '/elonezet/gazdi/qr',
        'connectionLost' => $name === 'qr-arrival-offline',
        ...(isset($waitStatuses[$name]) ? ['waitStatus' => $waitStatuses[$name]] : []),
    ])->name("gazdi.{$name}");
}

foreach ([
    'qr-walk-in' => ['qr-kod', ['kind' => 'form']],
    'qr-walk-in-paused' => ['qr-kod-szunetel', ['kind' => 'paused', 'message' => 'A kódkiadás most szünetel.']],
    'qr-walk-in-closed' => ['qr-kod-zarva', ['kind' => 'closed', 'opensAt' => '2027-01-14T10:00:00+01:00']],
    'qr-walk-in-limited' => ['qr-kod-korlat', ['kind' => 'rate_limited', 'retryAt' => '2027-01-13T16:05:00+01:00']],
    'qr-walk-in-issued' => ['qr-kod-kiadva', ['kind' => 'issued', 'code' => 'M6C9', 'issuedAt' => '2027-01-13T15:51:00+01:00', 'justIssued' => true]],
    'qr-walk-in-existing' => ['qr-kod-mar-van', ['kind' => 'issued', 'code' => 'M6C9', 'issuedAt' => '2027-01-13T15:51:00+01:00', 'justIssued' => false]],
    'qr-walk-in-offline' => ['qr-kod-nincs-kapcsolat', ['kind' => 'form']],
    'qr-walk-in-estimate' => ['qr-kod-becsles', ['kind' => 'issued', 'code' => 'M6C9', 'issuedAt' => '2027-01-13T15:51:00+01:00', 'justIssued' => false]],
    'qr-walk-in-estimate-soon' => ['qr-kod-becsles-hamarosan', ['kind' => 'issued', 'code' => 'M6C9', 'issuedAt' => '2027-01-13T15:51:00+01:00', 'justIssued' => false]],
    'qr-walk-in-estimate-called' => ['qr-kod-szolitjak', ['kind' => 'issued', 'code' => 'M6C9', 'issuedAt' => '2027-01-13T15:51:00+01:00', 'justIssued' => false]],
] as $name => [$slug, $state]) {
    Route::inertia("gazdi/{$slug}", 'Gazdi/QrWalkIn', [
        'state' => $state,
        'formUrl' => '/elonezet/gazdi/qr-kod',
        'entryHref' => '/elonezet/gazdi/qr',
        'complaintMaxLength' => 200,
        'submissionKey' => '00000000-0000-4000-8000-000000000009',
        'connectionLost' => $name === 'qr-walk-in-offline',
        ...(isset($waitStatuses[$name]) ? ['waitStatus' => $waitStatuses[$name]] : []),
    ])->name("gazdi.{$name}");
}

// A demóban csak a K7M4 + Bodri páros érvényes; minden más pár a semleges hibát kapja.
Route::post('gazdi/qr-erkezes', function (Request $request) {
    $data = $request->validate([
        'code' => ['required', 'string', 'size:4'],
        'petName' => ['required', 'string', 'max:60'],
    ], [
        'code.required' => 'Adja meg a négykarakteres behívókódot.',
        'code.size' => 'A behívókód négy karakterből áll.',
        'petName.required' => 'Adja meg a kisállat nevét.',
        'petName.max' => 'A név legfeljebb 60 karakter lehet.',
    ]);

    return to_route(
        strtoupper($data['code']) === 'K7M4' && mb_strtolower($data['petName']) === 'bodri'
            ? 'preview.gazdi.qr-arrival-done'
            : 'preview.gazdi.qr-arrival-mismatch',
    );
})->name('gazdi.qr-arrival.store');

Route::post('gazdi/qr-kod', function (Request $request) {
    $request->validate([
        'complaint' => ['required', 'string', 'max:200'],
        'species' => ['nullable', 'in:dog,cat,rabbit,small_rodent,other'],
    ], [
        'complaint.required' => 'Írja le röviden, mi a panasz.',
        'complaint.max' => 'A panasz legfeljebb 200 karakter lehet.',
        'species.in' => 'Válasszon a felsorolt fajok közül.',
    ]);

    return to_route('preview.gazdi.qr-walk-in-issued');
})->name('gazdi.qr-walk-in.store');
