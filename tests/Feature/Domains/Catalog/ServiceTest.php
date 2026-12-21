<?php

use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('elutasítja a nem pozitív vizithosszt', function (int $minutes) {
    Service::factory()->create(['duration_min' => $minutes]);
})->with(['nulla' => 0, 'negatív' => -10])->throws(QueryException::class, 'services_positive_duration');

it('egy munkatárs csak egyszer szerepelhet egy szolgáltatás engedélyező listáján', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $service->staff()->attach($staff);

    $service->staff()->attach($staff);
})->throws(QueryException::class, 'service_staff_pkey');

it('az új szolgáltatás alapból senkinél sem foglalható', function () {
    expect(Service::factory()->create()->staff)->toBeEmpty();
});
