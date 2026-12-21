<?php

use App\Domains\Availability\BookingRules;
use App\Domains\Catalog\ApprovalMode;
use Carbon\CarbonImmutable;

function rulesAt(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'Europe/Budapest');
}

/** @param  (callable(CarbonImmutable): bool)|null  $isOpen */
function acceptsManual(string $start, string $now, ?callable $isOpen = null): bool
{
    return app(BookingRules::class)->acceptsPublicStart(rulesAt($start), ApprovalMode::Manual, rulesAt($now), $isOpen ?? fn (): bool => true);
}

function acceptsAuto(string $start, string $now): bool
{
    return app(BookingRules::class)->acceptsPublicStart(rulesAt($start), ApprovalMode::Auto, rulesAt($now), fn (): bool => true);
}

it('automatikus jóváhagyásnál legalább 60 perccel későbbi kezdést fogad el', function () {
    expect(acceptsAuto('2027-01-11 10:50', '2027-01-11 10:00'))->toBeFalse()
        ->and(acceptsAuto('2027-01-11 11:00', '2027-01-11 10:00'))->toBeTrue();
});

it('az automatikus előzetes határt valódi percekben méri a tavaszi óraátállításkor', function () {
    $now = CarbonImmutable::parse('2027-03-28T01:30:00+01:00');
    $rules = app(BookingRules::class);
    $accepts = fn (string $start): bool => $rules->acceptsPublicStart(CarbonImmutable::parse($start), ApprovalMode::Auto, $now, fn (): bool => true);

    expect($accepts('2027-03-28T03:00:00+02:00'))->toBeFalse()
        ->and($accepts('2027-03-28T03:30:00+02:00'))->toBeTrue();
});

it('kézi jóváhagyásnál az előző előjegyzési munkanapon a kezdés órájáig fogad el (K4)', function (string $start, bool $accepted) {
    expect(acceptsManual($start, '2027-01-11 10:00'))->toBe($accepted);
})->with([
    'szerda 18:00, határidő kedd 18:00' => ['2027-01-13 18:00', true],
    'kedd 16:00, határidő hétfő 16:00' => ['2027-01-12 16:00', true],
    'kedd 09:50, határidő hétfő 09:50' => ['2027-01-12 09:50', false],
    'hétfő 16:00, határidő péntek 01-08' => ['2027-01-11 16:00', false],
    'hétfő 01-18 10:00, határidő péntek 01-15' => ['2027-01-18 10:00', true],
    'szombat 10:00, határidő péntek 01-15' => ['2027-01-16 10:00', true],
]);

it('a zárt napot kihagyja a kézi határidőnél', function () {
    $closedTuesday = fn (CarbonImmutable $day): bool => $day->toDateString() !== '2027-01-12';

    expect(acceptsManual('2027-01-13 18:00', '2027-01-11 18:00', $closedTuesday))->toBeTrue()
        ->and(acceptsManual('2027-01-13 18:00', '2027-01-11 18:01', $closedTuesday))->toBeFalse()
        ->and(acceptsManual('2027-01-13 18:00', '2027-01-11 18:01'))->toBeTrue();
});

it('a kézi határidő a helyi órához igazodik a tavaszi óraátállításkor', function () {
    expect(acceptsManual('2027-03-29 16:00', '2027-03-26 16:00'))->toBeTrue()
        ->and(acceptsManual('2027-03-29 16:00', '2027-03-26 16:01'))->toBeFalse();
});

it('a horizont a mai helyi naptól 30 naptári napig tart, mindkét vég benne van (K2)', function () {
    $horizon = app(BookingRules::class)->publicHorizon(rulesAt('2027-01-11 10:00'));

    expect($horizon['first']->format('Y-m-d H:i'))->toBe('2027-01-11 00:00')
        ->and($horizon['last']->format('Y-m-d H:i'))->toBe('2027-02-10 00:00')
        ->and(acceptsAuto('2027-02-10 19:50', '2027-01-11 10:00'))->toBeTrue()
        ->and(acceptsAuto('2027-02-11 10:00', '2027-01-11 10:00'))->toBeFalse()
        ->and(app(BookingRules::class)->publicHorizon(rulesAt('2027-03-20 10:00'))['last']->format('Y-m-d H:i P'))->toBe('2027-04-19 00:00 +02:00');
});

it('a múltbeli kezdést mindkét csatornán elutasítja, a személyzetnél nincs horizont (K3)', function () {
    $rules = app(BookingRules::class);
    $now = rulesAt('2027-01-11 10:00');

    expect(acceptsAuto('2027-01-11 09:50', '2027-01-11 10:00'))->toBeFalse()
        ->and(acceptsManual('2027-01-11 09:50', '2027-01-11 10:00'))->toBeFalse()
        ->and($rules->acceptsStaffStart(rulesAt('2027-01-11 09:50'), $now))->toBeFalse()
        ->and($rules->acceptsStaffStart(rulesAt('2027-01-11 10:00'), $now))->toBeTrue()
        ->and($rules->acceptsStaffStart(rulesAt('2027-06-01 10:00'), $now))->toBeTrue();
});

it('a PHP alapértelmezett időzónájától független', function () {
    $original = date_default_timezone_get();
    date_default_timezone_set('America/New_York');

    try {
        expect(acceptsManual('2027-01-12 09:50', '2027-01-11 10:00'))->toBeFalse()
            ->and(acceptsManual('2027-01-12 16:00', '2027-01-11 10:00'))->toBeTrue()
            ->and(acceptsAuto('2027-01-11 11:00', '2027-01-11 10:00'))->toBeTrue()
            ->and(app(BookingRules::class)->publicHorizon(CarbonImmutable::parse('2027-01-11 23:30', 'Europe/Budapest')->utc())['first']->toDateString())->toBe('2027-01-11');
    } finally {
        date_default_timezone_set($original);
    }
});
