@extends('mail.layout-text')

@section('content')
IDŐPONTJA MÓDOSULT – {{ $code ? 'Visszaigazolva' : 'Jóváhagyásra vár' }}

Kedves {!! $booking->ownerName !!}!

{!! $booking->petName !!} időpontját áthelyeztük. A korábbi időpont ({!! App\Mail\BookingMailData::formatDateTime($previousStartsAt) !!}) már nem érvényes, és a korábbi levelekben kapott behívókód és „Megérkeztem” link sem működik.

@include('mail.partials.details-text', ['withLocation' => true, 'timeLabel' => 'Új időpont'])

@if ($code)
@include('mail.partials.arrival-text')

@if ($cancelUrl)
@include('mail.partials.cancel-text')

@endif
Módosításhoz vagy lemondáshoz hívja a rendelőt: {!! config('clinic.phone') !!}
@else
Az új időpont még jóváhagyásra vár. Döntés után újabb levelet küldünk, abban lesz az új behívókód.

@if ($cancelUrl)
@include('mail.partials.cancel-text', ['withdraw' => true])

@endif
Kérdés esetén hívjon minket: {!! config('clinic.phone') !!}
@endif
@endsection
