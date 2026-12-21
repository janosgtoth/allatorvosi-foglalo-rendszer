Kisállat: {!! $booking->petName !!}
Vizit: {!! $booking->serviceName !!}
{!! $timeLabel ?? 'Időpont' !!}: {!! $booking->timeRangeLabel() !!}
Hossz: {!! $booking->durationMinutes !!} perc
Orvos: {!! $booking->staffName !!}
@if ($withLocation ?? false)
Helyszín: {!! config('clinic.address') !!}
@endif
