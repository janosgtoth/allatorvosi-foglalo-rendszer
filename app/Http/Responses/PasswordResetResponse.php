<?php

namespace App\Http\Responses;

use App\Http\Middleware\EnsureInternalNetwork;
use Illuminate\Http\Request;
use Laravel\Fortify\Http\Responses\PasswordResetResponse as FortifyPasswordResetResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sikeres jelszóbeállítás. Belső bejáraton a Fortify alapja (a bejelentkezésre visz). A nyilvános
 * bejáraton a bejelentkezés 404 volna, ezért a jelszó-beállító oldal marad, magyar visszajelzéssel.
 */
class PasswordResetResponse extends FortifyPasswordResetResponse
{
    public const PUBLIC_STATUS = 'A jelszava be van állítva. Bejelentkezni a rendelő gépén tud.';

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson() || EnsureInternalNetwork::isInternal($request)) {
            return parent::toResponse($request);
        }

        return back()->with('status', self::PUBLIC_STATUS);
    }
}
