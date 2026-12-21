{{ ($withdraw ?? false) ? 'Kérelem visszavonása' : 'Időpont lemondása' }}: {!! $cancelUrl !!}
{{ ($withdraw ?? false) ? 'Ha mégsem kéri az időpontot, a vizit kezdéséig visszavonhatja. A megnyíló oldalon kell jóváhagynia.' : 'Ha mégsem tudnak jönni, a vizit kezdéséig lemondhatja. A megnyíló oldalon kell jóváhagynia.' }}
