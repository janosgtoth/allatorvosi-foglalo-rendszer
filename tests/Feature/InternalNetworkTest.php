<?php

use App\Domains\Operations\Device;
use App\Http\Middleware\EnsureInternalNetwork;
use App\Http\Responses\PasswordResetResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

const EXTERNAL_IP = '203.0.113.10';
const INTERNAL_IP = '192.168.10.20';

it('külső címről a belső útvonalakat 404-gyel rejti el, bejelentkezve és párosított eszközzel is', function (string $method, string $uri) {
    Device::factory()->paired('kiosk-token')->create();
    Device::factory()->display()->paired('display-token')->create();

    $this->withServerVariables(['REMOTE_ADDR' => EXTERNAL_IP]);

    $this->{$method}($uri)->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->{$method}($uri)->assertNotFound();
    $this->withCookie(Device::COOKIE, 'kiosk-token')->{$method}($uri)->assertNotFound();
    $this->withCookie(Device::COOKIE, 'display-token')->{$method}($uri)->assertNotFound();
})->with([
    'napi nézet' => ['get', '/nap'],
    'vizit' => ['get', '/vizitek/nincs-ilyen'],
    'vizitművelet, lemondás' => ['post', '/vizitek/nincs-ilyen/lemondas'],
    'vizitművelet, átfoglalás' => ['post', '/vizitek/nincs-ilyen/atfoglalas'],
    'átfoglalás időpontjai' => ['get', '/vizitek/nincs-ilyen/atfoglalas'],
    'kézi foglalás' => ['post', '/nap/foglalasok'],
    'jegyművelet' => ['post', '/jegyek/1/behivas'],
    'admin, össznézet' => ['get', '/admin/osszesites'],
    'admin, eszközök' => ['get', '/admin/eszkozok'],
    'admin, fiókok' => ['get', '/admin/fiokok'],
    'admin, párosítás indítása' => ['post', '/admin/eszkozok'],
    'admin, szolgáltatásmenü' => ['get', '/admin/szolgaltatasok'],
    'admin, új szolgáltatás' => ['post', '/admin/szolgaltatasok'],
    'admin, szolgáltatás módosítása' => ['patch', '/admin/szolgaltatasok/1'],
    'admin, menüsorrend' => ['post', '/admin/szolgaltatasok/sorrend'],
    'admin, új kategória' => ['post', '/admin/szolgaltatasok/kategoriak'],
    'admin, kategória módosítása' => ['patch', '/admin/szolgaltatasok/kategoriak/1'],
    'admin, beosztás' => ['get', '/admin/beosztas'],
    'admin, új beosztási bejegyzés' => ['post', '/admin/beosztas/bejegyzesek'],
    'admin, beosztási bejegyzés törlése' => ['delete', '/admin/beosztas/bejegyzesek/1'],
    'admin, beosztás közzététele' => ['post', '/admin/beosztas/kozzetetel'],
    'admin, nyitvatartás' => ['put', '/admin/beosztas/nyitvatartas'],
    'admin, új műszak' => ['post', '/admin/beosztas/muszakok'],
    'admin, műszak törlése' => ['delete', '/admin/beosztas/muszakok/1'],
    'admin, hétváltás' => ['put', '/admin/beosztas/hetvaltas'],
    'admin, levélhibák' => ['get', '/admin/levelhibak'],
    'admin, levél újraküldése' => ['post', '/admin/levelhibak/1/ujrakuldes'],
    'admin, levélcím javítása' => ['patch', '/admin/levelhibak/1'],
    'sorszámkiadó' => ['get', '/sorszam'],
    'kódkérés' => ['post', '/sorszam'],
    'sorszámkiadó állapota' => ['get', '/sorszam/allapot'],
    'kódkiadás szüneteltetése' => ['put', '/varoterem/kodkiadas'],
    'kijelző' => ['get', '/kijelzo'],
    'kijelző állapota' => ['get', '/kijelzo/allapot'],
    'élő jelzés, csatorna-engedély' => ['post', '/broadcasting/auth'],
    'párosítás, sorszámkiadó' => ['post', '/sorszam/parositas'],
    'párosítás, kijelző' => ['post', '/kijelzo/parositas'],
    'bejelentkezés' => ['get', '/login'],
    'beállítások' => ['get', '/settings/profile'],
    'elfelejtett jelszó' => ['get', '/forgot-password'],
    'jelszólink kérése' => ['post', '/forgot-password'],
]);

it('belső címről a szokásos bejelentkezési és eszközszabályok érvényesek', function () {
    $this->withServerVariables(['REMOTE_ADDR' => INTERNAL_IP]);

    $this->get('/nap')->assertRedirect(route('login'));
    $this->get('/admin/eszkozok')->assertRedirect(route('login'));
    $this->get('/login')->assertOk();
    $this->get('/sorszam')->assertOk();
    $this->getJson('/kijelzo/allapot')->assertUnauthorized();
    $this->postJson('/sorszam')->assertUnauthorized();
});

it('a gazdi kezdőoldala belső és külső címről is elérhető', function (string $ip) {
    $this->withServerVariables(['REMOTE_ADDR' => $ip])->get('/')->assertOk();
})->with([EXTERNAL_IP, INTERNAL_IP]);

it('a gazdi foglalási útvonalai kívülről is elérhetők, a még csonk lépések is (nem 404)', function (string $method, string $uri, int $status) {
    $this->withServerVariables(['REMOTE_ADDR' => EXTERNAL_IP])->{$method}($uri)->assertStatus($status);
})->with([
    'vizit típusa szerint' => ['get', '/foglalas/tipus', 200],
    'munkatárs szerint' => ['get', '/foglalas/munkatars', 200],
    'legkorábbi időpont' => ['get', '/foglalas/legkorabbi', 200],
    'legkorábbi találat' => ['get', fn () => '/foglalas/legkorabbi/talalat?szolgaltatas='.Atvetel03Day::create()->vaccination->id, 200],
    'időpontválasztás' => ['get', fn () => '/foglalas/idopont?munkatars=barki&szolgaltatas='.Atvetel03Day::create()->vaccination->id, 200],
    'adatlap (vázlat nélkül: kezdőlapra)' => ['get', '/foglalas/adatok', 302],
    'adatlap mentése (vázlat nélkül: kezdőlapra)' => ['post', '/foglalas/adatok', 302],
    'összesítő (vázlat nélkül: kezdőlapra)' => ['get', '/foglalas/osszesites', 302],
    'beküldés (vázlat nélkül: kezdőlapra)' => ['post', '/foglalasok', 302],
    'eredmény (vázlat nélkül: kezdőlapra)' => ['get', '/foglalas/eredmeny', 302],
    'érkezési link (ismeretlen vizit: érvénytelen oldal)' => ['get', '/erkezes/00000000-0000-4000-8000-000000000000?v=1&s=x', 200],
    'érkezés jelzése (ismeretlen vizit: érvénytelen oldal)' => ['post', '/erkezes/00000000-0000-4000-8000-000000000000?v=1&s=x', 200],
    'QR-belépő (ajtómatrica)' => ['get', '/erkezes', 200],
    'QR-érkezés űrlapja' => ['get', '/erkezes/idoponttal', 200],
    'QR-érkezés beküldése (üres űrlap: validációs visszairányítás)' => ['post', '/erkezes/idoponttal', 302],
    'QR-kódkérés űrlapja' => ['get', '/erkezes/kodkeres', 200],
    'QR-kódkérés beküldése (üres űrlap: validációs visszairányítás)' => ['post', '/erkezes/kodkeres', 302],
]);

it('a nyilvános bejárat jelölésével belső címről is külsőnek számít', function () {
    $this->withServerVariables(['REMOTE_ADDR' => INTERNAL_IP])
        ->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, '1');

    $this->get('/nap')->assertNotFound();
    $this->get('/sorszam')->assertNotFound();
    $this->get('/')->assertOk();
});

it('megbízható proxy mögött a továbbított kliens-IP dönt', function (string $clientIp, int $status) {
    config(['trustedproxy.proxies' => '172.18.0.1']);

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])
        ->withHeader('X-Forwarded-For', $clientIp)
        ->get('/sorszam')
        ->assertStatus($status);
})->with([
    'külső kliens' => [EXTERNAL_IP, 404],
    'belső kliens' => [INTERNAL_IP, 200],
]);

it('nem megbízható forrás továbbított IP-címét figyelmen kívül hagyja', function () {
    $this->withServerVariables(['REMOTE_ADDR' => EXTERNAL_IP])
        ->withHeader('X-Forwarded-For', INTERNAL_IP)
        ->get('/sorszam')
        ->assertNotFound();
});

it('a jelszó-beállító link a nyilvános bejáraton is működik, és nem a belső bejelentkezésre visz', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    $resetPage = route('password.reset', ['token' => $token, 'email' => $user->email]);

    $this->withServerVariables(['REMOTE_ADDR' => EXTERNAL_IP])
        ->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, '1');

    $this->get($resetPage)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/reset-password')->where('status', null));

    $this->from($resetPage)
        ->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'uj-jelszo-2026',
            'password_confirmation' => 'uj-jelszo-2026',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect($resetPage);

    expect(Hash::check('uj-jelszo-2026', $user->fresh()->password))->toBeTrue();

    $this->get($resetPage)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('status', PasswordResetResponse::PUBLIC_STATUS));
});

it('belső bejáraton a sikeres jelszóbeállítás után a bejelentkezésre visz', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->withServerVariables(['REMOTE_ADDR' => INTERNAL_IP])
        ->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'uj-jelszo-2026',
            'password_confirmation' => 'uj-jelszo-2026',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', __('passwords.reset'));
});
