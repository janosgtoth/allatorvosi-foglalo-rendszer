@extends('mail.layout')

@section('preheader', 'A kérelemről a vizit kezdéséig nem született döntés.')
@section('status', 'Lejárt')
@section('title', 'Kérelme lejárt')

@section('content')
<p style="margin:0 0 16px;">Kedves {{ $booking->ownerName }}!</p>
<p style="margin:0 0 20px;">Sajnos {{ $booking->petName }} alábbi kérelméről a vizit kezdéséig nem született döntés, ezért a kérelem lejárt. Elnézést kérünk.</p>
@include('mail.partials.details')
<p style="margin:0;">Ha még szükség van a vizitre, kérjük, válasszon új időpontot, vagy hívjon minket: @include('mail.partials.phone')</p>
@endsection
