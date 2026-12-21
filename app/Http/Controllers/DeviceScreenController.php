<?php

namespace App\Http\Controllers;

use App\Domains\Operations\Device;
use App\Domains\Operations\DevicePairing;
use App\Domains\Operations\DeviceProfile;
use App\Domains\WaitingRoom\DisplayBoard;
use App\Domains\WaitingRoom\KioskStatus;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketSource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A két közös tablet képernyője, párosítása és eszközjoggal védett végpontjai. A nem párosított
 * tablet a saját képernyőjén írja be a kódot; személyzeti munkamenetet sosem kap.
 */
class DeviceScreenController extends Controller
{
    /** Ennyi hibás kód után egy percig nem fogad újat (IP-címenként). */
    private const MAX_FAILED_PAIRINGS = 5;

    /** Sorszámkiadónként legfeljebb ennyi új jegy percenként (K6). */
    private const MAX_KIOSK_TICKETS_PER_MINUTE = 10;

    public function kiosk(Request $request, KioskStatus $status): Response|RedirectResponse
    {
        $device = Device::fromRequest($request);

        if ($device?->profile === DeviceProfile::Display) {
            return to_route(DeviceProfile::Display->homeRoute());
        }

        return Inertia::render('Sorszam/Kiosk', [
            'state' => $device ? $status->current(CarbonImmutable::now(config('clinic.timezone'))) : ['kind' => 'unpaired'],
        ]);
    }

    /**
     * GET /sorszam/allapot: a kódkiadás állapota (KioskState). A tablet 30 másodpercenként kérdezi.
     */
    public function kioskState(KioskStatus $status): JsonResponse
    {
        return response()->json($status->current(CarbonImmutable::now(config('clinic.timezone'))));
    }

    public function display(Request $request, DisplayBoard $board): Response|RedirectResponse
    {
        $device = Device::fromRequest($request);

        if ($device?->profile === DeviceProfile::Kiosk) {
            return to_route(DeviceProfile::Kiosk->homeRoute());
        }

        $now = CarbonImmutable::now(config('clinic.timezone'));

        return Inertia::render('Kijelzo/Display', [
            'state' => $device ? $board->state($now) : ['current' => null, 'history' => []],
            'now' => $now->toIso8601String(),
            'connection' => 'online',
            'paired' => $device !== null,
            'live' => true,
        ]);
    }

    public function pair(Request $request, DevicePairing $pairing, string $profile): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Írja be a párosítókódot!']);

        $limiterKey = 'device-pairing:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_FAILED_PAIRINGS)) {
            throw ValidationException::withMessages(['code' => 'Túl sok hibás próbálkozás. Kérjük, várjon egy percet.']);
        }

        $paired = $pairing->redeem(DeviceProfile::from($profile), $request->string('code')->toString(), $request->ip());

        if ($paired === null) {
            RateLimiter::hit($limiterKey, 60);

            throw ValidationException::withMessages(['code' => 'A kód hibás vagy lejárt. Kérjen új kódot az admin felület Eszközök oldalán.']);
        }

        // A közös tableten nem maradhat személyzeti bejelentkezés.
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route($paired['device']->profile->homeRoute())->withCookie(cookie(
            Device::COOKIE,
            $paired['token'],
            minutes: 60 * 24 * 365 * 5,
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    /**
     * POST /sorszam: időpont nélküli jegy a sorszámkiadóról (KioskState). Az aznap ismételt requestKey ugyanazt
     * a kódot adja, és nem számít bele az eszközönkénti percenkénti korlátba (K6).
     */
    public function issueTicket(Request $request, TicketIssuer $issuer, KioskStatus $status): JsonResponse
    {
        $requestKey = $request->validate(['requestKey' => ['required', 'uuid']], [
            'requestKey.required' => 'Hiányzik a kódkérés azonosítója. Kérjük, próbálja újra.',
            'requestKey.uuid' => 'A kódkérés azonosítója érvénytelen. Kérjük, próbálja újra.',
        ])['requestKey'];

        /** @var Device $device */
        $device = $request->attributes->get('device');
        $limiterKey = 'kiosk-tickets:'.$device->id;

        $isRepeat = $issuer->walkInFor($requestKey) !== null;
        $state = $status->current(CarbonImmutable::now(config('clinic.timezone')));

        // Szünetben és zárva nincs új jegy; az ismételt kulcs a már kiadott kódot kapja vissza.
        if ($state['kind'] !== 'ready' && ! $isRepeat) {
            return response()->json($state);
        }

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_KIOSK_TICKETS_PER_MINUTE) && ! $isRepeat) {
            return response()->json(['kind' => 'paused', 'message' => 'Most túl sok kódkérés érkezett. Kérjük, várjon egy percet.']);
        }

        $ticket = $issuer->issueWalkIn(TicketSource::Kiosk, $requestKey);

        if ($ticket->wasRecentlyCreated) {
            RateLimiter::hit($limiterKey, 60);
        }

        return response()->json([
            'kind' => 'issued',
            'code' => $ticket->code,
            'resetAfterSeconds' => config('clinic.waiting_room.kiosk_reset_seconds'),
        ]);
    }

    /**
     * GET /kijelzo/allapot: a kijelző képe (DisplayStateResponse) és a szerver ideje, amelyből a kliens
     * a következő lejáratig hátralévő időt számolja.
     */
    public function displayState(DisplayBoard $board): JsonResponse
    {
        $now = CarbonImmutable::now(config('clinic.timezone'));

        return response()->json([...$board->state($now), 'now' => $now->toIso8601String()]);
    }
}
