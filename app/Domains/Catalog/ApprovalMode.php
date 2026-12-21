<?php

namespace App\Domains\Catalog;

/**
 * Kézi: „Kérelem elküldése”, pending állapot. Automatikus: „Időpont foglalása”, rögtön confirmed (TS ApprovalMode).
 */
enum ApprovalMode: string
{
    case Manual = 'manual';
    case Auto = 'auto';
}
