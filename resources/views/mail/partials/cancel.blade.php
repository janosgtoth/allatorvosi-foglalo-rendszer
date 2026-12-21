{{--
    Lemondási vagy visszavonási link ($cancelUrl; 'withdraw' => true a függő kérelemhez). A megnyitás még nem mond le.
--}}
@php
    $label = ($withdraw ?? false) ? 'Kérelem visszavonása' : 'Időpont lemondása';
@endphp
<p style="margin:0 0 16px;">{{ ($withdraw ?? false) ? 'Ha mégsem kéri az időpontot, a vizit kezdéséig visszavonhatja:' : 'Ha mégsem tudnak jönni, a vizit kezdéséig lemondhatja:' }} <a href="{{ $cancelUrl }}" class="text-link" style="color:#006A6F;font-weight:700;">{{ $label }}</a>. A megnyíló oldalon kell jóváhagynia.</p>
