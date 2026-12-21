<?php

namespace App\Http\Middleware;

use App\Domains\Operations\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Eszközvégpont (device:kiosk, device:display): minden kérésnél ellenőrzi a süti tokenjét, a visszavonást
 * és a profilt. Nincs vagy visszavont eszköz: 401. Másik profil: 403, a kettő nem cserélhető fel.
 */
class EnsureDevice
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $profile): Response
    {
        $device = Device::fromRequest($request);

        abort_if($device === null, 401, 'Ez az eszköz nincs párosítva, vagy a hozzáférését visszavonták.');
        abort_if($device->profile->value !== $profile, 403, 'Ez az eszköz ehhez nem jogosult.');

        $request->attributes->set('device', $device);

        return $next($request);
    }
}
