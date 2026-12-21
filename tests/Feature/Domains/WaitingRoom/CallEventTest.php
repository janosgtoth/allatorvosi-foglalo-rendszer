<?php

use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('a hívássorszám egyedi', function () {
    CallEvent::factory()->create(['sequence' => 7]);

    CallEvent::factory()->create(['sequence' => 7]);
})->throws(QueryException::class, 'call_events_sequence_unique');

it('a legutóbbi hívás a legnagyobb sorszámú, nem a legutoljára rögzített', function () {
    $ticket = Ticket::factory()->create();
    foreach ([5, 9, 7] as $sequence) {
        CallEvent::factory()->for($ticket)->create(['sequence' => $sequence]);
    }

    expect($ticket->latestCall->sequence)->toBe(9);
});

it('a budapesti 16:00-s hívás 15:00Z-ként tárolódik', function () {
    CallEvent::factory()->create(['called_at' => CarbonImmutable::parse('2027-01-13 16:00', 'Europe/Budapest')]);

    expect(DB::scalar("select to_char(called_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI') from call_events"))
        ->toBe('2027-01-13 15:00');
});

it('a jegykiadás kulcsa egyedi', function () {
    $requestKey = (string) Str::uuid();
    Ticket::factory()->create(['request_key' => $requestKey]);

    Ticket::factory()->create(['request_key' => $requestKey]);
})->throws(QueryException::class, 'tickets_request_key_unique');

it('kulcs nélküli jegyből több is lehet', function () {
    Ticket::factory()->count(2)->create(['request_key' => null]);

    expect(Ticket::count())->toBe(2);
});

it('a jegy tömbalakja nem tartalmazza a panaszt', function () {
    $ticket = Ticket::factory()->qr()->create();

    expect($ticket->fresh()->toArray())->not->toHaveKey('complaint')->toHaveKey('species');
});
