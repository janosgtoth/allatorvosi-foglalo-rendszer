<?php

/*
 * A rendelő nyilvános adatai (KOVETELMENYEK 1.) egy helyen: a felületek, a levelek és a nyomtatványok innen olvassák.
 * A saját rendelőd adatait a .env-ben add meg (CLINIC_*); az alapértékek kitalált minták.
 */
return [

    'name' => env('CLINIC_NAME', 'Minta Állatorvosi Rendelő'),

    // A fejlécekben és a matricán megjelenő rövid név.
    'short_name' => env('CLINIC_SHORT_NAME', 'Minta Rendelő'),

    'address' => env('CLINIC_ADDRESS', '1234 Budapest, Minta utca 1.'),

    'phone' => env('CLINIC_PHONE', '+36 1 234 5678'),

    // A rendelő Facebook-oldala a főoldal alján (https://www.facebook.com/...). Üresen vagy más címmel a blokk nem jelenik meg.
    'facebook_page_url' => env('FACEBOOK_PAGE_URL'),

    // A rendelő helyi ideje: a levelekben minden időpont így jelenik meg.
    'timezone' => 'Europe/Budapest',

    /*
     * Belső hálózatok (CIDR, vesszővel elválasztva). Csak innen érhető el a személyzeti, admin-,
     * párosítási, sorszámkiadó és kijelzőútvonal; máshonnan 404 (docs/UZEMELTETES.md).
     * Élesben szűkítsd a rendelő saját alhálózatára, pl. 192.168.10.0/24. Docker Desktopon ne szűkítsd:
     * ott minden kérés az átjáró címéről érkezik, a határ a LAN_BIND_IP portkötése.
     */
    'internal_networks' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'INTERNAL_NETWORKS',
        '127.0.0.0/8,::1/128,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16',
    ))))),

    /*
     * Foglalási szabályok (ATVETEL 03, BookingRules). Az előzetes határ és a horizont csak a gazdi
     * foglalójára vonatkozik; a személyzet bármely jövőbeli kezdést foglalhat.
     */
    'booking' => [
        // A kezdési rács percben, a helyi éjfélhez igazítva. A rácsnál rövidebb, annak osztójaként megadott vizit a saját hosszával lép.
        'grid_minutes' => (int) env('BOOKING_GRID_MINUTES', 10),
        // Ennyi naptári nappal előre foglalhat a gazdi (a mai nap + ennyi, mindkét vég benne van).
        'horizon_days' => (int) env('BOOKING_HORIZON_DAYS', 30),
        // Automatikus jóváhagyásnál a kezdés legalább ennyi perccel később legyen.
        'auto_lead_minutes' => (int) env('BOOKING_AUTO_LEAD_MINUTES', 60),
        // Kézi jóváhagyásnál az előjegyzési munkanapok (ISO hétnap: 1 = hétfő … 7 = vasárnap).
        'manual_deadline_weekdays' => array_map('intval', array_filter(array_map('trim', explode(',', (string) env(
            'BOOKING_MANUAL_DEADLINE_WEEKDAYS',
            '1,2,3,4,5',
        ))))),
        // Ennyi ezredmásodpercig vár a foglalás a beosztás zárára.
        'lock_timeout_ms' => (int) env('BOOKING_LOCK_TIMEOUT_MS', 3000),
    ],

    // Az érkezés (e-mailes link, QR) a kezdés előtt ennyi perctől a tervezett végéig jelezhető. Csak az ArrivalWindow olvassa.
    'arrival_opens_before_minutes' => (int) env('ARRIVAL_OPENS_BEFORE_MINUTES', 10),

    /*
     * Váróterem (KOVETELMENYEK 5–6., ATVETEL 05): a rendelő .env-ből állíthatja, adminfelület nincs.
     */
    'waiting_room' => [
        // Ennyi percig látszik egy hívás a kijelzőn.
        'call_visible_minutes' => (int) env('CALL_VISIBLE_MINUTES', 10),
        // Ennyi másodperc után törli a sorszámkiadó a kiadott kódot a képernyőről.
        'kiosk_reset_seconds' => (int) env('KIOSK_RESET_SECONDS', 30),
        // Az előzmények száma a kijelzőn; legfeljebb 3, mert az elrendezés erre méretezett.
        'display_history' => min(3, (int) env('DISPLAY_HISTORY', 3)),
        // A gazdi telefonos becsléséhez egy ellátás hossza percben, amíg nincs mai lezárt jegy (05/13).
        'estimate_fallback_minutes' => (int) env('WAITING_ESTIMATE_FALLBACK_MIN', 15),
    ],

    /*
     * Kéréskorlátok a nyilvános végpontokon: kérés percenként, IP-címenként, IPv6-nál /64 előtagonként
     * (AppServiceProvider, RateLimiter::for). A kulcs a korlát neve; az E2E-példány .env-ből emelheti.
     */
    'rate_limits_daily' => [
        // POST /foglalasok naponta: egy szkript se foglalhassa el órák alatt a kínálatot
        'public-booking' => (int) env('RATE_LIMIT_PUBLIC_BOOKING_DAILY', 20),
    ],
    'rate_limits' => [
        // GET /foglalas*, /erkezes*
        'public-pages' => (int) env('RATE_LIMIT_PUBLIC_PAGES', 60),
        // Adatlap és QR-űrlap (POST)
        'public-forms' => (int) env('RATE_LIMIT_PUBLIC_FORMS', 20),
        // POST /foglalasok
        'public-booking' => (int) env('RATE_LIMIT_PUBLIC_BOOKING', 10),
        // POST /erkezes/{public_id} (e-mailes „Megérkeztem”)
        'arrival' => (int) env('RATE_LIMIT_ARRIVAL', 10),
    ],

];
