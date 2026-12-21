<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
});

/** Vázlat nélküli beküldés: a kezdőlapra visz, de a korlát számol. */
function prlSubmit(string $ip): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('booking.store'));
}

it('a foglalás beküldése naponta legfeljebb 20-szor sikerül egy IP-címről', function () {
    foreach ([10, 10] as $batch) {
        for ($request = 1; $request <= $batch; $request++) {
            prlSubmit('203.0.113.10')->assertRedirect(route('home'));
        }
        $this->travel(2)->minutes();
    }

    prlSubmit('203.0.113.10')->assertTooManyRequests()->assertSee('Túl sok kérés');
    prlSubmit('203.0.113.11')->assertRedirect(route('home'));

    $this->travel(1)->days();
    prlSubmit('203.0.113.10')->assertRedirect(route('home'));
});

it('IPv6-címnél a korlát a /64 előtag szerint számol', function () {
    for ($request = 1; $request <= 10; $request++) {
        prlSubmit("2001:db8:1:2::{$request}")->assertRedirect(route('home'));
    }

    prlSubmit('2001:db8:1:2:ffff:ffff:ffff:ffff')->assertTooManyRequests();
    prlSubmit('2001:db8:1:3::1')->assertRedirect(route('home'));
});
