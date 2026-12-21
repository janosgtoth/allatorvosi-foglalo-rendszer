<?php

use App\Domains\Schedule\OpeningHoursSummary;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Admin\MailFailureController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\ServiceCatalogController;
use App\Http\Controllers\ArrivalController;
use App\Http\Controllers\ArrivalStatusController;
use App\Http\Controllers\Booking\BookingCatalogController;
use App\Http\Controllers\Booking\BookingSlotController;
use App\Http\Controllers\Booking\BookingSubmissionController;
use App\Http\Controllers\CancellationController;
use App\Http\Controllers\DeviceScreenController;
use App\Http\Controllers\QrArrivalController;
use App\Http\Controllers\QrWalkInController;
use App\Http\Controllers\Staff\AppointmentController;
use App\Http\Controllers\Staff\DayController;
use App\Http\Controllers\Staff\KioskIssuingController;
use App\Http\Controllers\Staff\TicketController;
use App\Http\Middleware\EnsureInternalNetwork;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Nyilvános útvonalak: az internetes bejáraton is elérhetők. Minden más webes útvonal belső
 * (EnsureInternalNetwork, KOVETELMENYEK 2.). Új nyilvános útvonal csak ebbe a csoportba kerülhet,
 * és a docker/caddy/Caddyfile nyilvános listájába is fel kell venni (docs/UZEMELTETES.md).
 */
Route::withoutMiddleware(EnsureInternalNetwork::class)->group(function () {
    // Gazdi kezdőoldal: vendégként, regisztráció nélkül. A rendelő adatai közös propként (HandleInertiaRequests).
    // A nyitvatartás a heti mintából, alatta a horizont zárásai és eltérései (demó-visszajelzés 12).
    Route::get('/', fn (OpeningHoursSummary $openingHours) => Inertia::render('Gazdi/Home', [
        'entries' => [
            'byService' => route('booking.by-service'),
            'byStaff' => route('booking.by-staff'),
            'earliest' => route('booking.earliest'),
        ],
        'openingHours' => $openingHours->weekly(),
        'openingExceptions' => $openingHours->upcomingExceptions(now()),
        // A Facebook Page Plugin címe (demó-visszajelzés 13). Csak facebook.com oldal ágyazható be, más cím üresnek számít.
        'facebookEmbedUrl' => preg_match('~^https://(www\.)?facebook\.com/\S+$~', (string) config('clinic.facebook_page_url'))
            ? 'https://www.facebook.com/plugins/page.php?'.http_build_query([
                'href' => config('clinic.facebook_page_url'),
                'tabs' => 'timeline',
                'width' => 500,
                'height' => 500,
                'adapt_container_width' => 'true',
                'small_header' => 'true',
            ])
            : null,
    ]))->name('home');

    // A gazdi foglalása (ATVETEL 04): a három keresési út katalóguslépései (07), az időpont (08) és a beküldés (09).
    Route::middleware('throttle:public-pages')->group(function () {
        Route::get('foglalas/tipus', [BookingCatalogController::class, 'byService'])->name('booking.by-service');
        Route::get('foglalas/tipus/munkatars', [BookingCatalogController::class, 'byServiceStaff'])->name('booking.by-service.staff');
        Route::get('foglalas/munkatars', [BookingCatalogController::class, 'byStaff'])->name('booking.by-staff');
        Route::get('foglalas/munkatars/szolgaltatas', [BookingCatalogController::class, 'byStaffServices'])->name('booking.by-staff.services');
        Route::get('foglalas/legkorabbi', [BookingCatalogController::class, 'earliest'])->name('booking.earliest');
        Route::get('foglalas/legkorabbi/talalat', [BookingSlotController::class, 'earliest'])->name('booking.earliest.result');
        Route::get('foglalas/idopont', [BookingSlotController::class, 'index'])->name('booking.slots');
        Route::get('foglalas/adatok', [BookingSubmissionController::class, 'details'])->name('booking.details');
        Route::get('foglalas/osszesites', [BookingSubmissionController::class, 'summary'])->name('booking.summary');
        Route::get('foglalas/eredmeny', [BookingSubmissionController::class, 'result'])->name('booking.result');
    });
    Route::post('foglalas/adatok', [BookingSubmissionController::class, 'storeDetails'])
        ->middleware('throttle:public-forms')->name('booking.details.store');
    Route::post('foglalasok', [BookingSubmissionController::class, 'store'])
        ->middleware('throttle:public-booking')->name('booking.store');

    // Az e-mailes érkezési link (ATVETEL 04/02): aláírás ?v=&s=, a GET semmit nem ír.
    Route::get('erkezes/{appointment:public_id}', [ArrivalController::class, 'show'])
        ->whereUuid('appointment')->middleware('throttle:public-pages')->name('arrival.show');
    Route::post('erkezes/{appointment:public_id}', [ArrivalController::class, 'store'])
        ->whereUuid('appointment')->middleware('throttle:arrival')->name('arrival.store');

    // Az e-mailes lemondás és kérelem-visszavonás (demó-visszajelzés 05): ugyanaz az aláírás külön céllal, a GET semmit nem ír.
    Route::get('lemondas/{appointment}', [CancellationController::class, 'show'])
        ->whereUuid('appointment')->middleware('throttle:public-pages')->name('cancellation.show');
    Route::post('lemondas/{appointment}', [CancellationController::class, 'store'])
        ->whereUuid('appointment')->middleware('throttle:public-forms')->name('cancellation.store');

    // QR-belépő (ATVETEL 05/14, ADR-0001): az ajtómatrica ide visz, két választással; élő jegysütivel a saját jegyre (05/13).
    Route::get('erkezes', [QrWalkInController::class, 'entry'])
        ->middleware('throttle:public-pages')->name('qr.entry');

    // QR-érkezés előjegyzéssel (ATVETEL 04/03, ADR-0001): behívókód + kisállatnév.
    Route::get('erkezes/idoponttal', [QrArrivalController::class, 'show'])
        ->middleware('throttle:public-pages')->name('qr.arrival');
    Route::post('erkezes/idoponttal', [QrArrivalController::class, 'store'])
        ->middleware('throttle:public-forms')->name('qr.arrival.store');

    // Kódkérés telefonon időpont nélkül (ATVETEL 05/09, ADR-0001): panasz, opcionális faj; IP-korlát a vezérlőben.
    Route::get('erkezes/kodkeres', [QrWalkInController::class, 'show'])
        ->middleware('throttle:public-pages')->name('arrival.walk-in');
    Route::post('erkezes/kodkeres', [QrWalkInController::class, 'store'])
        ->middleware('throttle:public-forms')->name('arrival.walk-in.store');

    // A gazdi telefonjának 30 másodperces lekérdezése (ATVETEL 05/13): a süti saját jegye és a várakozási becslés.
    Route::get('erkezes/allapot', ArrivalStatusController::class)
        ->middleware('throttle:public-pages')->name('arrival.status');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // A kit irányítópultja helyett a napi nézet a kezdőlap (Fortify home: /dashboard).
    Route::redirect('dashboard', '/nap')->name('dashboard');

    // Munkamenetzár (block): a Reverb miatti újraolvasás és egy művelet ne írja felül egymás munkamenetét (a toast elveszne).
    Route::get('nap', DayController::class)->block()->name('staff.day');
    Route::get('nap/jovahagyasra-var', [DayController::class, 'pending'])->block()->name('staff.pending');
    Route::post('nap/foglalasok', [AppointmentController::class, 'store'])->block()->name('staff.bookings.store');
    Route::get('nap/legkorabbi', [AppointmentController::class, 'earliest'])->name('staff.bookings.earliest');
    Route::get('vizitek/{appointment:public_id}', [AppointmentController::class, 'show'])->name('staff.appointments.show');
    Route::get('vizitek/{appointment:public_id}/atfoglalas', [AppointmentController::class, 'rescheduleOptions'])
        ->name('staff.appointments.reschedule-options');
    Route::post('vizitek/{appointment:public_id}/{action}', [AppointmentController::class, 'perform'])
        ->whereIn('action', ['elfogadas', 'elutasitas', 'lemondas', 'erkeztetes', 'nem-jelent-meg', 'atfoglalas'])
        ->block()->name('staff.appointments.perform');
    Route::post('jegyek/{ticket}/{action}', [TicketController::class, 'perform'])
        ->whereIn('action', ['behivas', 'ismetles', 'vissza-a-sorba', 'ellatas-kezdete', 'ellatas-vege', 'ervenytelenites'])
        ->block()->name('staff.tickets.perform');
    Route::put('varoterem/kodkiadas', [KioskIssuingController::class, 'update'])->name('waiting-room.issuing.update');
});

// Admin: a jogot a policy ellenőrzi (munkatársnak 403).
Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('osszesites', OverviewController::class)->name('overview');

    Route::get('fiokok', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('fiokok', [AccountController::class, 'store'])->name('accounts.store');
    Route::patch('fiokok/{user}', [AccountController::class, 'update'])->name('accounts.update');

    Route::get('eszkozok', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('eszkozok', [DeviceController::class, 'store'])->name('devices.store');
    Route::get('eszkozok/qr-matrica', [DeviceController::class, 'sticker'])->name('devices.sticker');
    Route::post('eszkozok/{device}/visszavonas', [DeviceController::class, 'revoke'])->name('devices.revoke');
    Route::delete('eszkozok/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');

    Route::get('szolgaltatasok', [ServiceCatalogController::class, 'index'])->name('services.index');
    Route::post('szolgaltatasok', [ServiceCatalogController::class, 'storeService'])->name('services.store');
    Route::post('szolgaltatasok/sorrend', [ServiceCatalogController::class, 'reorder'])->name('services.reorder');
    Route::patch('szolgaltatasok/{service}', [ServiceCatalogController::class, 'updateService'])->name('services.update');
    Route::post('szolgaltatasok/kategoriak', [ServiceCatalogController::class, 'storeCategory'])->name('categories.store');
    Route::patch('szolgaltatasok/kategoriak/{category}', [ServiceCatalogController::class, 'updateCategory'])->name('categories.update');

    Route::get('beosztas', [ScheduleController::class, 'index'])->name('schedule.index');
    Route::post('beosztas/bejegyzesek', [ScheduleController::class, 'store'])->name('schedule.blocks.store');
    Route::delete('beosztas/bejegyzesek/{block}', [ScheduleController::class, 'destroy'])->name('schedule.blocks.destroy');
    Route::post('beosztas/kozzetetel', [ScheduleController::class, 'publish'])->name('schedule.publish');
    Route::put('beosztas/nyitvatartas', [ScheduleController::class, 'updateOpeningHours'])->name('schedule.opening-hours.update');
    Route::post('beosztas/muszakok', [ScheduleController::class, 'storeShiftRule'])->name('schedule.shift-rules.store');
    Route::delete('beosztas/muszakok/{rule}', [ScheduleController::class, 'destroyShiftRule'])->name('schedule.shift-rules.destroy');
    Route::put('beosztas/hetvaltas', [ScheduleController::class, 'updateWeekParity'])->name('schedule.week-parity.update');
    Route::post('beosztas/rendelok', [ScheduleController::class, 'storeRoom'])->name('schedule.rooms.store');
    Route::delete('beosztas/rendelok/{room}', [ScheduleController::class, 'destroyRoom'])->name('schedule.rooms.destroy');

    Route::get('levelhibak', [MailFailureController::class, 'index'])->name('mail-failures.index');
    Route::post('levelhibak/{outboxMail}/ujrakuldes', [MailFailureController::class, 'retry'])->name('mail-failures.retry');
    Route::patch('levelhibak/{outboxMail}', [MailFailureController::class, 'update'])->name('mail-failures.update');
});

// A két közös tablet. A nem párosított képernyő és a kód beváltása eszköz nélkül is elérhető,
// a többi végpont eszközjoggal (device:<profil>); a két profil nem cserélhető fel.
Route::get('sorszam', [DeviceScreenController::class, 'kiosk'])->name('kiosk.show');
Route::post('sorszam', [DeviceScreenController::class, 'issueTicket'])->middleware('device:kiosk')->name('kiosk.tickets.store');
Route::get('sorszam/allapot', [DeviceScreenController::class, 'kioskState'])->middleware('device:kiosk')->name('kiosk.state');
Route::post('sorszam/parositas', [DeviceScreenController::class, 'pair'])->defaults('profile', 'kiosk')->name('kiosk.pair');
Route::get('kijelzo', [DeviceScreenController::class, 'display'])->name('display.show');
Route::get('kijelzo/allapot', [DeviceScreenController::class, 'displayState'])->middleware('device:display')->name('display.state');
Route::post('kijelzo/parositas', [DeviceScreenController::class, 'pair'])->defaults('profile', 'display')->name('display.pair');

require __DIR__.'/settings.php';

// Előnézet kitalált demóadattal: helyi és E2E-környezetben (a böngészős próba a fejlesztői adatbázis nélkül nézi); tesztben és élesben nincs.
if (app()->environment('local', 'e2e')) {
    require __DIR__.'/preview.php';
}
