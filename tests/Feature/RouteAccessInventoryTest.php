<?php

use App\Domains\WaitingRoom\KioskStatus;
use App\Http\Middleware\EnsureInternalNetwork;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/*
 * Hozzáférés-leltár (ATVETEL 06/02): minden regisztrált útvonal (a vendor útvonalai is) egy védelmi osztályba
 * tartozik, és minden admin-, illetve módosító munkatársi útvonal mögött képesség-ellenőrzés áll. Új útvonalnál
 * ez a teszt bukik el, amíg valamelyik osztályba (és ha kell, a lenti listába) fel nem kerül.
 */

uses(RefreshDatabase::class);

/**
 * A keretrendszer saját végpontjai (URI szerint); a védelmüket a megjegyzés mondja.
 *
 * @return array<string, string>
 */
function inventoryFrameworkRoutes(): array
{
    return [
        'up' => 'állapotjelzés, adat nélkül; a nyilvános Caddy-bejárat nem engedi ki',
        'broadcasting/auth' => 'belső; a csatornajogot a routes/channels.php dönti el (BroadcastAuthTest)',
        'storage/{path}' => 'csak érvényes aláírással (Laravel ServeFile/ReceiveFile); a nyilvános bejárat nem engedi ki',
    ];
}

/**
 * A nem párosított tablet képernyője és a kód beváltása (kéréskorlát a vezérlőben, MAX_FAILED_PAIRINGS).
 *
 * @return list<string>
 */
function inventoryPairingRoutes(): array
{
    return ['kiosk.show', 'kiosk.pair', 'display.show', 'display.pair'];
}

/**
 * Képesség-ellenőrzés a vezérlőben (Gate/Policy) vagy a FormRequest authorize()-ában, ami a route-ból nem látszik.
 * Kulcs: útvonalnév; érték: [ellenőrzés, bizonyító teszt: "fájl › tesztnév"].
 *
 * @return array<string, array{0: string, 1: string}>
 */
function inventoryCheckedInController(): array
{
    $accounts = 'tests/Feature/Admin/AccountControllerTest.php › a munkatársnak 403-at ad a fiókkezelésre';
    $devices = 'tests/Feature/Admin/DeviceControllerTest.php › a munkatárs nem indíthat párosítást és nem kezelheti az eszközöket';
    $catalog = 'tests/Feature/Admin/ServiceCatalogTest.php › a munkatársnak 403-at ad minden szolgáltatásmenü-útvonalon';
    $schedule = 'tests/Feature/Admin/ScheduleControllerTest.php › a munkatársnak 403-at ad minden beosztás-útvonalon';
    $weekPattern = 'tests/Feature/Admin/WeekPatternTest.php › a vendéget a bejelentkezésre küldi, a munkatársnak 403-at ad';
    $mail = 'tests/Feature/Admin/MailFailureControllerTest.php › a munkatárs mindhárom végponton 403-at kap, a vendég a bejelentkezésre jut';

    return [
        'admin.overview' => ['Gate overview.view', 'tests/Feature/Admin/OverviewControllerTest.php › a munkatársnak 403-at ad, a vendéget a bejelentkezésre küldi'],
        'admin.accounts.index' => ['UserPolicy::viewAny (accounts.manage)', $accounts],
        'admin.accounts.store' => ['StoreAccountRequest → UserPolicy::create', $accounts],
        'admin.accounts.update' => ['UpdateAccountRequest → UserPolicy::update', $accounts],
        'admin.devices.index' => ['DevicePolicy::viewAny (devices.manage)', $devices],
        'admin.devices.store' => ['DevicePolicy::create', $devices],
        'admin.devices.sticker' => ['DevicePolicy::viewAny', $devices],
        'admin.devices.revoke' => ['DevicePolicy::update', $devices],
        'admin.devices.destroy' => ['DevicePolicy::delete', $devices],
        'admin.services.index' => ['ServicePolicy::viewAny (catalog.manage)', $catalog],
        'admin.services.store' => ['ServiceRequest → ServicePolicy', $catalog],
        'admin.services.update' => ['ServiceRequest → ServicePolicy', $catalog],
        'admin.services.reorder' => ['ServicePolicy::reorder', $catalog],
        'admin.categories.store' => ['CategoryRequest → CategoryPolicy', $catalog],
        'admin.categories.update' => ['CategoryRequest → CategoryPolicy', $catalog],
        'admin.schedule.index' => ['ScheduleBlockPolicy::viewAny (schedule.manage)', $schedule],
        'admin.schedule.blocks.store' => ['ScheduleBlockRequest → ScheduleBlockPolicy::create', $schedule],
        'admin.schedule.blocks.destroy' => ['ScheduleBlockPolicy::delete', $schedule],
        'admin.schedule.publish' => ['ScheduleBlockPolicy::publish', $schedule],
        'admin.schedule.opening-hours.update' => ['ScheduleBlockPolicy::create', $weekPattern],
        'admin.schedule.shift-rules.store' => ['ShiftRuleRequest → ScheduleBlockPolicy::create', $weekPattern],
        'admin.schedule.shift-rules.destroy' => ['ScheduleBlockPolicy::create', $weekPattern],
        'admin.schedule.week-parity.update' => ['ScheduleBlockPolicy::create', $weekPattern],
        'admin.schedule.rooms.store' => ['ScheduleBlockPolicy::create', $weekPattern],
        'admin.schedule.rooms.destroy' => ['ScheduleBlockPolicy::create', $weekPattern],
        'admin.mail-failures.index' => ['Gate mail-failures.manage', $mail],
        'admin.mail-failures.retry' => ['Gate mail-failures.manage', $mail],
        'admin.mail-failures.update' => ['Gate mail-failures.manage', $mail],
        'staff.bookings.store' => ['StaffPolicy::book (appointments.manage-own/-any)', 'tests/Feature/Staff/ManualBookingTest.php › a munkatárs más naptárába nem foglalhat (404), az admin igen'],
        'staff.appointments.perform' => ['AppointmentPolicy::update', 'tests/Feature/Staff/DayControllerTest.php › 404-et ad más orvos vizitjére közvetlen GET és POST kéréssel is'],
        'staff.tickets.perform' => ['TicketPolicy::update (waiting-room.manage)', 'tests/Feature/WaitingRoom/TicketControllerTest.php › jog nélkül 403, vendégnek bejelentkezés, eszközsütivel sem érhető el; ismeretlen művelet 404'],
        'waiting-room.issuing.update' => ['ClinicSettingsPolicy::updateKioskIssuing (waiting-room.manage)', 'tests/Feature/RouteAccessInventoryTest.php › a kódkiadás szüneteltetése jog nélkül 403, és a beállítás nem változik'],
    ];
}

/**
 * Módosító munkatársi útvonalak képesség nélkül: csak a saját fiókot érintik, vagy csak átirányítanak (név, ennek híján URI).
 *
 * @return list<string>
 */
function inventoryOwnAccountRoutes(): array
{
    return [
        'dashboard', 'settings', 'profile.update', 'user-password.update', 'logout', 'verification.send',
        'password.confirm.store', 'two-factor.enable', 'two-factor.confirm', 'two-factor.disable',
        'two-factor.regenerate-recovery-codes',
    ];
}

function inventoryKey(RoutingRoute $route): string
{
    return $route->getName() ?? $route->uri();
}

/**
 * Az útvonal védelmi osztálya, vagy null, ha egyikbe sem esik. Sorrendben az első találat dönt.
 */
function inventoryClassify(RoutingRoute $route): ?string
{
    $name = (string) $route->getName();
    $middleware = $route->gatherMiddleware();
    $has = fn (string $prefix): bool => collect($middleware)->contains(fn ($m) => is_string($m) && ($m === $prefix || str_starts_with($m, $prefix.':')));

    return match (true) {
        str_starts_with($name, 'preview.') => app()->environment('local', 'e2e') ? 'csak fejlesztés' : null,
        array_key_exists($route->uri(), inventoryFrameworkRoutes()) => 'keretrendszer',
        in_array(EnsureInternalNetwork::class, $route->excludedMiddleware(), true),
        in_array($name, EnsureInternalNetwork::PUBLIC_ROUTES, true) => 'nyilvános',
        // Innentől minden belső: a web csoport nélkül az EnsureInternalNetwork sem futna.
        ! in_array('web', $middleware, true) => null,
        in_array($name, inventoryPairingRoutes(), true) => 'párosítás',
        in_array('device:kiosk', $middleware, true), in_array('device:display', $middleware, true) => 'eszköz',
        $has('guest') => 'vendég',
        $has('auth') => 'munkatárs',
        default => null,
    };
}

/** Admin- vagy módosító munkatársi útvonal, amely mögött képesség-ellenőrzés kell. */
function inventoryNeedsCapability(RoutingRoute $route): bool
{
    return inventoryClassify($route) === 'munkatárs'
        && (str_starts_with($route->uri(), 'admin/') || array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) !== []);
}

/**
 * @return array{unclassified: array<int, string>, unchecked: array<int, string>}
 */
function inventoryFindings(): array
{
    $routes = collect(Route::getRoutes()->getRoutes());
    $describe = fn (RoutingRoute $route): string => implode('|', $route->methods()).' /'.$route->uri().' ('.($route->getName() ?? 'névtelen').')';
    $checked = [...array_keys(inventoryCheckedInController()), ...inventoryOwnAccountRoutes()];

    return [
        'unclassified' => $routes->filter(fn (RoutingRoute $route) => inventoryClassify($route) === null)->map($describe)->values()->all(),
        'unchecked' => $routes->filter(fn (RoutingRoute $route) => inventoryNeedsCapability($route)
            && ! collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:'))
            && ! in_array(inventoryKey($route), $checked, true))->map($describe)->values()->all(),
    ];
}

it('minden útvonal egy védelmi osztályba tartozik, és minden admin- és módosító munkatársi útvonal mögött képesség-ellenőrzés áll', function () {
    expect(inventoryFindings())->toBe(['unclassified' => [], 'unchecked' => []]);
});

it('a vezérlőben ellenőrzött és a saját fiókos lista minden eleme élő, képességet igénylő útvonal, és a bizonyító teszt létezik', function () {
    $needing = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => inventoryNeedsCapability($route))->map(fn (RoutingRoute $route) => inventoryKey($route));

    expect(array_diff([...array_keys(inventoryCheckedInController()), ...inventoryOwnAccountRoutes()], $needing->all()))->toBe([]);

    foreach (inventoryCheckedInController() as $route => [, $proof]) {
        [$file, $testName] = explode(' › ', $proof, 2);

        expect(str_contains((string) file_get_contents(base_path($file)), "('{$testName}'"))->toBeTrue("{$route}: hiányzó bizonyíték ({$proof})");
    }
});

it('egy védelem nélküli útvonal és egy képesség nélküli módosító munkatársi útvonal bebuktatja a leltárt', function () {
    Route::middleware('web')->get('_leltar-proba', fn () => 'nyitott')->name('leltar.nyitott');
    Route::middleware(['web', 'auth'])->post('_leltar-proba', fn () => 'írás')->name('leltar.iras');

    expect(inventoryFindings())->toBe([
        'unclassified' => ['GET|HEAD /_leltar-proba (leltar.nyitott)'],
        'unchecked' => ['POST /_leltar-proba (leltar.iras)'],
    ]);
});

it('a kódkiadás szüneteltetése jog nélkül 403, és a beállítás nem változik', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('waiting-room.issuing.update'), ['paused' => true, 'message' => 'Ebédszünet.'])
        ->assertForbidden();

    expect(KioskStatus::settings()['issuingPaused'])->toBeFalse();
});

it('a tárhely-útvonal aláírás nélkül nem olvas és nem fogad fájlt', function () {
    $this->get('/storage/proba.txt')->assertForbidden();
    $this->put('/storage/proba.txt', ['x' => 'y'])->assertForbidden();
});
