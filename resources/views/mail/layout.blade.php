{{--
    Közös levélkeret a „Sorszám” irányban: türkiz sáv a logóval, fehér lap tinta szöveggel, lábléc a rendelő adataival.
    E-mail-kliensek miatt: táblázatos elrendezés, inline stílusok, a sötét mód a <style> blokk felülírásaival.
    Szakaszok: preheader, tone (pending | confirmed | neutral), status, title, content.
    A status és a tone a mail.partials.details táblájának „Állapot” sorában jelenik meg.
--}}
@php
    $clinic = config('clinic');
    $sans = "'Atkinson Hyperlegible Next','Atkinson Hyperlegible','Segoe UI',Roboto,Helvetica,Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="hu">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $clinic['name'] }}</title>
<style>
    body { margin: 0; padding: 0; -webkit-text-size-adjust: 100%; }
    @media (prefers-color-scheme: dark) {
        .bg-ground { background-color: #121517 !important; }
        .bg-card { background-color: #1E2124 !important; }
        .bg-paper { background-color: #2A2F32 !important; }
        .text-ink { color: #F3F6F5 !important; }
        .text-mute { color: #B4BEBD !important; }
        .text-link { color: #5FD4D9 !important; }
        .border-ink { border-color: #F3F6F5 !important; }
        .border-line { border-color: #3A4245 !important; }
        .tone-pending { color: #F2C46B !important; border-color: #F2C46B !important; }
        .tone-confirmed { color: #5FD4D9 !important; border-color: #5FD4D9 !important; }
        .tone-neutral { color: #F3F6F5 !important; border-color: #F3F6F5 !important; }
    }
    @media (max-width: 480px) {
        .px { padding-left: 20px !important; padding-right: 20px !important; }
    }
</style>
</head>
<body class="bg-ground" style="margin:0;padding:0;background-color:#DDE6E5;">
<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;">@yield('preheader')</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="bg-ground" style="background-color:#DDE6E5;">
<tr>
<td align="center" style="padding:24px 12px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">
    <tr>
        <td class="px" style="background-color:#12BAC0;border-radius:8px 8px 0 0;padding:20px 28px;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td style="background-color:#FFFFFF;border-radius:8px;padding:10px 14px;">
                        <span style="display:block;font-family:{{ $sans }};font-size:20px;line-height:26px;font-weight:800;color:#1E2124;">{{ $clinic['name'] }}</span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td class="bg-card text-ink px" style="background-color:#FFFFFF;border-radius:0 0 8px 8px;padding:28px 28px 32px;font-family:{{ $sans }};font-size:17px;line-height:26px;color:#1E2124;">
            <h1 class="text-ink" style="margin:0 0 20px;font-size:26px;line-height:32px;font-weight:800;color:#1E2124;">@yield('title')</h1>
            @yield('content')
        </td>
    </tr>
    <tr>
        <td class="text-mute px" style="padding:20px 28px 8px;font-family:{{ $sans }};font-size:14px;line-height:21px;color:#5B6466;">
            <strong class="text-ink" style="color:#1E2124;">{{ $clinic['name'] }}</strong><br>
            {{ $clinic['address'] }}<br>
            Telefon: @include('mail.partials.phone')
        </td>
    </tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td>
</tr>
</table>
</body>
</html>
