<?php

use Illuminate\Support\Facades\DB;

test('az adatbázis magyar ábécérendben rendez', function () {
    $names = DB::table(DB::raw("(values ('Pál'), ('Ödön'), ('Csaba'), ('Ottó'), ('Czakó')) as t(name)"))
        ->orderBy('name')
        ->pluck('name')
        ->all();

    // Angol rendezésnél Csaba, Czakó, Ödön, Ottó lenne.
    expect($names)->toBe(['Czakó', 'Csaba', 'Ottó', 'Ödön', 'Pál']);
});
