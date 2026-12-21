{{--
    Közös magyar hibaoldal: a kódonkénti nézetek (a keretrendszer angol oldalait felülírva) és a 4xx/5xx is ezt töltik be. Szándékosan Vite nélkül,
    hogy akkor is megjelenjen, ha a frontend-összeállítás nem érhető el.
--}}
@php
    $status = $exception->getStatusCode();
    [$title, $message] = [
        401 => ['Bejelentkezés szükséges', 'Az oldal megtekintéséhez be kell jelentkeznie.'],
        403 => ['Nincs hozzáférése', 'Ehhez az oldalhoz nincs jogosultsága.'],
        404 => ['Az oldal nem található', 'Lehet, hogy elírták a címet, vagy az oldal már nem létezik.'],
        419 => ['Az oldal lejárt', 'Biztonsági okból az űrlap lejárt. Kérjük, töltse újra az oldalt, és próbálja újra.'],
        429 => ['Túl sok kérés', 'Kérjük, várjon egy percet, és próbálja újra.'],
        500 => ['Hiba történt', 'A rendszerben hiba történt. Kérjük, próbálja újra később.'],
        503 => ['Átmenetileg nem elérhető', 'A rendszert éppen karbantartjuk. Kérjük, próbálja újra néhány perc múlva.'],
    ][$status] ?? ($status >= 500
        ? ['Hiba történt', 'A rendszerben hiba történt. Kérjük, próbálja újra később.']
        : ['A kérés nem teljesíthető', 'Kérjük, ellenőrizze a címet, és próbálja újra.']);
    $phone = config('clinic.phone');
@endphp
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} – {{ config('clinic.name') }}</title>
    <style>
        html { color-scheme: light; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #DDE6E5; color: #1E2124;
            font-family: 'Atkinson Hyperlegible Next', 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 18px; line-height: 1.5; }
        main { box-sizing: border-box; width: min(100% - 32px, 560px); margin: 24px 0; padding: 32px 28px; background: #FFFFFF; border-top: 8px solid #12BAC0; border-radius: 8px; }
        .code { margin: 0 0 8px; font-weight: 700; color: #5B6466; }
        h1 { margin: 0 0 12px; font-size: 28px; line-height: 1.2; }
        p { margin: 0 0 16px; }
        a { color: #006A6F; font-weight: 700; }
        a:focus-visible { outline: 3px solid #1E2124; outline-offset: 3px; }
        .actions { display: flex; flex-wrap: wrap; gap: 12px 24px; margin-top: 24px; }
        .actions a { display: inline-flex; align-items: center; min-height: 48px; }
    </style>
</head>
<body>
<main>
    <p class="code">{{ $status }}</p>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    <p>Sürgős esetben hívja a rendelőt: <a href="tel:{{ str_replace(' ', '', $phone) }}">{{ $phone }}</a></p>
    <div class="actions">
        <a href="{{ url('/') }}">Vissza a kezdőoldalra</a>
    </div>
</main>
</body>
</html>
