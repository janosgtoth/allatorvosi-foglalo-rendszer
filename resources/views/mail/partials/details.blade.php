{{-- A vizit adatai hajszálvonalas sorokban. A panasz szövege szándékosan nem szerepel. --}}
@php
    $status = $__env->yieldContent('status');
    $tone = $__env->yieldContent('tone', 'neutral');
    $toneColor = ['pending' => '#8A5A00', 'confirmed' => '#006A6F'][$tone] ?? '#1E2124';
    $rows = [
        'Kisállat' => $booking->petName,
        'Vizit' => $booking->serviceName,
        ($timeLabel ?? 'Időpont') => $booking->timeRangeLabel(),
        'Hossz' => $booking->durationMinutes.' perc',
        'Orvos' => $booking->staffName,
    ];

    if ($withLocation ?? false) {
        $rows['Helyszín'] = config('clinic.address');
    }
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;border-collapse:collapse;">
    @if ($status !== '')
        <tr>
            <td class="text-mute border-line" style="width:96px;padding:10px 12px 10px 0;border-top:1px solid #C9D3D2;font-size:15px;line-height:24px;color:#5B6466;vertical-align:middle;">Állapot</td>
            <td class="border-line" style="padding:10px 0;border-top:1px solid #C9D3D2;vertical-align:middle;"><span class="tone-{{ $tone }}" style="display:inline-block;border:2px solid {{ $toneColor }};border-radius:999px;padding:0 12px;font-size:14px;line-height:22px;font-weight:700;color:{{ $toneColor }};">{{ $status }}</span></td>
        </tr>
    @endif
    @foreach ($rows as $label => $value)
        <tr>
            <td class="text-mute border-line" style="width:96px;padding:10px 12px 10px 0;border-top:1px solid #C9D3D2;{{ $loop->last ? 'border-bottom:1px solid #C9D3D2;' : '' }}font-size:15px;line-height:24px;color:#5B6466;vertical-align:top;">{{ $label }}</td>
            <td class="text-ink border-line" style="padding:10px 0;border-top:1px solid #C9D3D2;{{ $loop->last ? 'border-bottom:1px solid #C9D3D2;' : '' }}font-size:17px;line-height:24px;font-weight:700;color:#1E2124;vertical-align:top;">{{ $value }}</td>
        </tr>
    @endforeach
</table>
