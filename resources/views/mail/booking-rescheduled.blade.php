@extends('mail.layout')

@section('preheader', $code ? 'Új behívókód: '.$code.'. A korábbi kód és link már nem érvényes.' : 'Az új időpont jóváhagyásra vár. A korábbi link már nem érvényes.')
@section('tone', $code ? 'confirmed' : 'pending')
@section('status', $code ? 'Visszaigazolva' : 'Jóváhagyásra vár')
@section('title', 'Időpontja módosult')

@section('content')
<p style="margin:0 0 16px;">Kedves {{ $booking->ownerName }}!</p>
<p style="margin:0 0 20px;">{{ $booking->petName }} időpontját áthelyeztük. A korábbi időpont ({{ App\Mail\BookingMailData::formatDateTime($previousStartsAt) }}) már nem érvényes, és a korábbi levelekben kapott behívókód és „Megérkeztem” link sem működik.</p>
@include('mail.partials.details', ['withLocation' => true, 'timeLabel' => 'Új időpont'])
@if ($code)
@include('mail.partials.arrival')
@if ($cancelUrl)
@include('mail.partials.cancel')
@endif
<p style="margin:0;">Módosításhoz vagy lemondáshoz hívja a rendelőt: @include('mail.partials.phone')</p>
@else
<p style="margin:0 0 16px;">Az új időpont még jóváhagyásra vár. Döntés után újabb levelet küldünk, abban lesz az új behívókód.</p>
@if ($cancelUrl)
@include('mail.partials.cancel', ['withdraw' => true])
@endif
<p style="margin:0;">Kérdés esetén hívjon minket: @include('mail.partials.phone')</p>
@endif
@endsection
