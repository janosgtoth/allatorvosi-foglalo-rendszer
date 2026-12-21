@extends('mail.layout-text')

@section('content')
KÉRELMÉT NEM TUDJUK ELFOGADNI – Elutasítva

Kedves {!! $booking->ownerName !!}!

Sajnos {!! $booking->petName !!} alábbi vizitkérelmét nem tudjuk elfogadni. Az időpontot felszabadítottuk.

@include('mail.partials.details-text')

Kérjük, válasszon másik időpontot, vagy hívjon minket: {!! config('clinic.phone') !!}
@endsection
