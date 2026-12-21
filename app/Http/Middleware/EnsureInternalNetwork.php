<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Belső útvonal (KOVETELMENYEK 2.): a munkatársi, admin-, párosítási, sorszámkiadó és kijelzőútvonal csak
 * a rendelő hálózatából érhető el. Máshonnan 404, hogy a létezése se derüljön ki.
 *
 * A web csoport minden útvonalára fut (alapból zárt); a nyilvános útvonalak a routes/web.php-ban
 * kifejezetten kivételt kapnak. A nyilvános Caddy-bejárat jelölő fejlécet tesz minden kérésre: ezzel
 * akkor is külsőnek számít a kérés, ha a kliens címe a Docker vagy egy alagút mögött belsőnek látszik.
 */
class EnsureInternalNetwork
{
    public const PUBLIC_ENTRANCE_HEADER = 'X-Foglalo-Public-Entrance';

    /**
     * A Fortify jelszó-beállító oldala és mentése (útvonalnév szerint, mert a Fortify regisztrálja őket):
     * a meghívó- és jelszólevél linkje bárhonnan megnyílik (felhasználói döntés, 2026-12-15).
     * A /forgot-password belső marad. A docker/caddy/Caddyfile nyilvános listájában is szerepelnek.
     */
    public const PUBLIC_ROUTES = ['password.reset', 'password.update'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::isInternal($request) || $request->routeIs(self::PUBLIC_ROUTES), 404);

        return $next($request);
    }

    /**
     * A rendelő hálózatából, nem a nyilvános bejáraton érkezett-e a kérés.
     */
    public static function isInternal(Request $request): bool
    {
        return ! $request->headers->has(self::PUBLIC_ENTRANCE_HEADER)
            && IpUtils::checkIp((string) $request->ip(), config('clinic.internal_networks'));
    }
}
