@extends('mail.layout')

@section('preheader', 'A behívókód és a „Megérkeztem” link már nem érvényes.')
@section('status', 'Lemondva')
@section('title', 'Időpontja lemondva')

@section('content')
<p style="margin:0 0 16px;">Kedves {{ $booking->ownerName }}!</p>
<p style="margin:0 0 20px;">{{ $booking->petName }} alábbi időpontja lemondva. A behívókód és a „Megérkeztem” link már nem érvényes.</p>
@include('mail.partials.details')
<p style="margin:0;">Ha új időpontra van szüksége, kérjük, válasszon újat, vagy hívjon minket: @include('mail.partials.phone')</p>
@endsection
