{{--
    Behívókód jegycsonkként és a „Megérkeztem” gomb ($code, $arrivalUrl).
    A csonk: tintakeret, oldalt félköríves bevágás, szaggatott tépővonal. Lekerekítés nélküli kliensben (Outlook) szögletes.
--}}
@php
    $ink = '2px solid #1E2124';
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0" class="bg-paper" style="margin:4px 0 24px;border-collapse:separate;background-color:#F3F6F5;">
    <tr>
        <td class="border-ink" style="width:10px;border-top:{{ $ink }};border-left:{{ $ink }};border-radius:8px 0 0 0;font-size:0;line-height:0;">&nbsp;</td>
        <td rowspan="3" class="border-ink" style="padding:14px 18px 14px 8px;border-top:{{ $ink }};border-bottom:{{ $ink }};vertical-align:middle;white-space:nowrap;">
            <div class="text-mute" style="font-size:12px;line-height:16px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#5B6466;">Behívókód</div>
            <div class="text-ink" style="font-family:'Atkinson Hyperlegible Mono',Consolas,Menlo,'Courier New',monospace;font-size:44px;line-height:52px;font-weight:800;letter-spacing:0.06em;color:#1E2124;">{{ $code }}</div>
        </td>
        <td rowspan="3" class="text-ink border-ink" style="padding:14px 8px 14px 18px;border-top:{{ $ink }};border-bottom:{{ $ink }};border-left:2px dashed #1E2124;vertical-align:middle;font-size:15px;line-height:21px;color:#1E2124;">
            A váróteremben ezzel a kóddal hívjuk be.
        </td>
        <td class="border-ink" style="width:10px;border-top:{{ $ink }};border-right:{{ $ink }};border-radius:0 8px 0 0;font-size:0;line-height:0;">&nbsp;</td>
    </tr>
    <tr>
        <td class="bg-card border-ink" style="width:10px;height:20px;border-top:{{ $ink }};border-right:{{ $ink }};border-bottom:{{ $ink }};border-radius:0 12px 12px 0;background-color:#FFFFFF;font-size:0;line-height:0;">&nbsp;</td>
        <td class="bg-card border-ink" style="width:10px;height:20px;border-top:{{ $ink }};border-left:{{ $ink }};border-bottom:{{ $ink }};border-radius:12px 0 0 12px;background-color:#FFFFFF;font-size:0;line-height:0;">&nbsp;</td>
    </tr>
    <tr>
        <td class="border-ink" style="width:10px;border-bottom:{{ $ink }};border-left:{{ $ink }};border-radius:0 0 0 8px;font-size:0;line-height:0;">&nbsp;</td>
        <td class="border-ink" style="width:10px;border-bottom:{{ $ink }};border-right:{{ $ink }};border-radius:0 0 8px 0;font-size:0;line-height:0;">&nbsp;</td>
    </tr>
</table>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;">
    <tr>
        <td style="border-radius:8px;background-color:#007E84;">
            <a href="{{ $arrivalUrl }}" style="display:inline-block;padding:14px 32px;border-radius:8px;font-size:18px;line-height:24px;font-weight:700;color:#FFFFFF;text-decoration:none;">Megérkeztem</a>
        </td>
    </tr>
</table>
<p style="margin:0 0 16px;">Amikor megérkezett a rendelőbe, nyomja meg a gombot, majd a megnyíló oldalon hagyja jóvá. Az ajtón lévő QR-kóddal is jelezheti érkezését.</p>
<p class="text-mute" style="margin:0 0 16px;font-size:15px;line-height:22px;color:#5B6466;">Ha a gomb nem működik, nyissa meg ezt a linket:<br><a href="{{ $arrivalUrl }}" class="text-link" style="color:#006A6F;word-break:break-all;">{{ $arrivalUrl }}</a></p>
