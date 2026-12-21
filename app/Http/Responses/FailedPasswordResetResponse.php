<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Http\Responses\FailedPasswordResetResponse as FortifyFailedPasswordResetResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sikertelen jelszóbeállítás. Ismeretlen címre is a lejárt-link szöveget adja, hogy a nyilvános
 * végpont ne árulja el, létezik-e az adott munkatársi cím.
 */
class FailedPasswordResetResponse extends FortifyFailedPasswordResetResponse
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $this->status = Password::INVALID_TOKEN;

        return parent::toResponse($request);
    }
}
