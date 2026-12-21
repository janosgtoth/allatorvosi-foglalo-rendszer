<?php

/*
 * Megbízható fordított proxyk a valódi kliens-IP-hez (a Laravel TrustProxies middleware olvassa).
 * Alapból üres: a Caddy php_fastcgi-n át adja a kérést, így a REMOTE_ADDR a Caddyhoz kapcsolódó
 * kliens címe, nem a fejlécé. Ha a Caddy elé másik proxy vagy alagút kerül, ide annak a címét
 * (CIDR, vesszővel) kell írni, és ugyanezt a CADDY_TRUSTED_PROXIES-be is (docker/caddy/Caddyfile), különben
 * a Caddy a továbbított fejlécet a proxy címével írja felül.
 */
return [

    'proxies' => env('TRUSTED_PROXIES'),

];
