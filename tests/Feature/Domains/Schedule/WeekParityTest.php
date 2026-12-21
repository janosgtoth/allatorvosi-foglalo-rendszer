<?php

use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\WeekParity;
use App\Domains\Schedule\WeekParityCalendar;
use App\Domains\Schedule\WeekParityMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function parityOn(string $date): WeekParity
{
    return app(WeekParityCalendar::class)->parityOf(CarbonImmutable::parse($date, 'Europe/Budapest'));
}

it('beállítás nélkül az ISO-hétszám paritását adja (ATVETEL 02 · 4.)', function (string $date, int $isoWeek, WeekParity $parity) {
    expect(CarbonImmutable::parse($date, 'Europe/Budapest')->isoWeek())->toBe($isoWeek)
        ->and(parityOn($date))->toBe($parity);
})->with([
    '2026-12-28, 53. hét' => ['2026-12-28', 53, WeekParity::Odd],
    '2027-01-04, 1. hét' => ['2027-01-04', 1, WeekParity::Odd],
    '2027-01-11, 2. hét' => ['2027-01-11', 2, WeekParity::Even],
]);

it('rögzített módban a horgonyhétfő hete páratlan, onnan hetente vált, előtte is', function (string $date, WeekParity $parity) {
    ClinicSettings::current()->fill([
        'week_parity_mode' => WeekParityMode::Anchored,
        'week_parity_anchor' => '2026-12-28',
    ])->save();

    expect(parityOn($date))->toBe($parity);
})->with([
    'a horgony' => ['2026-12-28', WeekParity::Odd],
    'egy héttel később' => ['2027-01-04', WeekParity::Even],
    'ugyanannak a hétnek a vasárnapja' => ['2027-01-10', WeekParity::Even],
    'két héttel később' => ['2027-01-11', WeekParity::Odd],
    'a horgony előtti hét' => ['2026-12-21', WeekParity::Even],
]);

it('a horgony csak hétfő lehet', function () {
    ClinicSettings::current()->fill([
        'week_parity_mode' => WeekParityMode::Anchored,
        'week_parity_anchor' => '2026-12-29',
    ])->save();
})->throws(ValidationException::class, 'A hétváltás kezdőnapja csak hétfő lehet.');

it('rögzített módhoz horgony kell', function () {
    ClinicSettings::current()->fill(['week_parity_mode' => WeekParityMode::Anchored])->save();
})->throws(ValidationException::class, 'A rögzített hétváltáshoz meg kell adni a kezdő hétfőt.');
