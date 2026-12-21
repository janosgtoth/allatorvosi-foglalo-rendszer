@extends('mail.layout-text')

@section('content')
KÉRELMÉT MEGKAPTUK – Jóváhagyásra vár

Kedves {!! $booking->ownerName !!}!

Megkaptuk {!! $booking->petName !!} vizitkérelmét. Az időpontot félretettük, de még jóváhagyásra vár.

@include('mail.partials.details-text', ['withLocation' => true])

Döntés után újabb levelet küldünk. A behívókódot és az érkezési linket a visszaigazoló levélben kapja meg. Ha a vizit kezdéséig nem születik döntés, a kérelem lejár.

@if ($cancelUrl)
@include('mail.partials.cancel-text', ['withdraw' => true])

@endif
Sürgős esetben ne várjon a válaszra, hívjon minket: {!! config('clinic.phone') !!}
@endsection
