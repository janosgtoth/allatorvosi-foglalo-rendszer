@extends('mail.layout')

@section('preheader', 'Behívókód: '.$code.'. Érkezéskor nyomja meg a „Megérkeztem” gombot.')
@section('tone', 'confirmed')
@section('status', 'Visszaigazolva')
@section('title', 'Időpontja visszaigazolva')

@section('content')
<p style="margin:0 0 16px;">Kedves {{ $booking->ownerName }}!</p>
<p style="margin:0 0 20px;">Visszaigazoltuk {{ $booking->petName }} időpontját. Várjuk Önöket!</p>
@include('mail.partials.details', ['withLocation' => true])
@include('mail.partials.arrival')
@if ($cancelUrl)
@include('mail.partials.cancel')
@endif
<p style="margin:0;">Módosításhoz vagy lemondáshoz hívja a rendelőt: @include('mail.partials.phone')</p>
@endsection
