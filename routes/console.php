<?php

use Illuminate\Support\Facades\Schedule;

// A zár az adatbázisos cache-ben túléli az újraindítást, ezért a lejárata rövid (alapból 24 óra lenne).

// Várótermi nap végi lezárás (05/10, K2): az előző napok nyitva maradt jegyei.
Schedule::command('foglalo:varoterem-napzaras')->dailyAt('00:10')->timezone(config('clinic.timezone'))->withoutOverlapping(60);

// Éjszakai anonimizálás (04/05), a 00:10-es nap végi lezárás után. 03:30: a tavaszi óraátállítás éjjelén a 02:00–03:00 nem létezik.
Schedule::command('foglalo:anonymize')->dailyAt('03:30')->timezone(config('clinic.timezone'))->withoutOverlapping(60);

// Függő kérelem lejárata a kezdéskor (04/13, K7).
Schedule::command('foglalo:expire-pending')->everyMinute()->withoutOverlapping(5);

// Bemutatópéldány (06/09): éjszakai visszaállítás a demó alapállapotára. Csak APP_ENV=demo mellett fut.
Schedule::command('foglalo:demo-reset')->dailyAt('03:00')->timezone(config('clinic.timezone'))->environments('demo')->withoutOverlapping(60);
