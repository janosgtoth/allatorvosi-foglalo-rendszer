@extends('mail.layout')

@section('preheader', 'Az időpont még jóváhagyásra vár. Döntés után újabb levelet küldünk.')
@section('tone', 'pending')
@section('status', 'Jóváhagyásra vár')
@section('title', 'Kérelmét megkaptuk')

@section('content')
<p style="margin:0 0 16px;">Kedves {{ $booking->ownerName }}!</p>
<p style="margin:0 0 20px;">Megkaptuk {{ $booking->petName }} vizitkérelmét. Az időpontot félretettük, de még jóváhagyásra vár.</p>
@include('mail.partials.details', ['withLocation' => true])
<p style="margin:0 0 16px;">Döntés után újabb levelet küldünk. A behívókódot és az érkezési linket a visszaigazoló levélben kapja meg. Ha a vizit kezdéséig nem születik döntés, a kérelem lejár.</p>
@if ($cancelUrl)
@include('mail.partials.cancel', ['withdraw' => true])
@endif
<p style="margin:0;">Sürgős esetben ne várjon a válaszra, hívjon minket: @include('mail.partials.phone')</p>
@endsection
