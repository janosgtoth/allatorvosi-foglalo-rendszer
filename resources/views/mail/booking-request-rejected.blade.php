@extends('mail.layout')

@section('preheader', 'A kért időpontot nem tudjuk elfogadni. Kérjük, válasszon másikat.')
@section('status', 'Elutasítva')
@section('title', 'Kérelmét nem tudjuk elfogadni')

@section('content')
<p style="margin:0 0 16px;">Kedves {{ $booking->ownerName }}!</p>
<p style="margin:0 0 20px;">Sajnos {{ $booking->petName }} alábbi vizitkérelmét nem tudjuk elfogadni. Az időpontot felszabadítottuk.</p>
@include('mail.partials.details')
<p style="margin:0;">Kérjük, válasszon másik időpontot, vagy hívjon minket: @include('mail.partials.phone')</p>
@endsection
