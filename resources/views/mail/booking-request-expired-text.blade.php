@extends('mail.layout-text')

@section('content')
KÉRELME LEJÁRT

Kedves {!! $booking->ownerName !!}!

Sajnos {!! $booking->petName !!} alábbi kérelméről a vizit kezdéséig nem született döntés, ezért a kérelem lejárt. Elnézést kérünk.

@include('mail.partials.details-text')

Ha még szükség van a vizitre, kérjük, válasszon új időpontot, vagy hívjon minket: {!! config('clinic.phone') !!}
@endsection
