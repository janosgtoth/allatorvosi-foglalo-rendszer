<?php

namespace App\Domains\Catalog;

/**
 * Nyilvános: a gazdi is foglalhatja. Belső: csak a személyzet, a megfelelő védett sávba (TS ServiceVisibility).
 */
enum ServiceVisibility: string
{
    case Public = 'public';
    case Internal = 'internal';
}
