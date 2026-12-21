<?php

namespace App\Domains\Catalog;

/**
 * Foglalási csatorna. Nyilvános: a gazdi foglalója. Személyzet: a kézi foglalás és a belső írások.
 */
enum Channel: string
{
    case Public = 'public';
    case Staff = 'staff';
}
