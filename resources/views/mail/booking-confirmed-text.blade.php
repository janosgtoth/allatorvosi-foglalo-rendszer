@extends('mail.layout-text')

@section('content')
IDŐPONTJA VISSZAIGAZOLVA

Kedves {!! $booking->ownerName !!}!

Visszaigazoltuk {!! $booking->petName !!} időpontját. Várjuk Önöket!

@include('mail.partials.details-text', ['withLocation' => true])

@include('mail.partials.arrival-text')

@if ($cancelUrl)
@include('mail.partials.cancel-text')

@endif
Módosításhoz vagy lemondáshoz hívja a rendelőt: {!! config('clinic.phone') !!}
@endsection
