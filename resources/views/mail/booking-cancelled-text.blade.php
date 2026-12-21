@extends('mail.layout-text')

@section('content')
IDŐPONTJA LEMONDVA

Kedves {!! $booking->ownerName !!}!

{!! $booking->petName !!} alábbi időpontja lemondva. A behívókód és a „Megérkeztem” link már nem érvényes.

@include('mail.partials.details-text')

Ha új időpontra van szüksége, kérjük, válasszon újat, vagy hívjon minket: {!! config('clinic.phone') !!}
@endsection
