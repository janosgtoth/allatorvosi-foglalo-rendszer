<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Staff\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

test('a vizitet és a naptárat a saját orvos és az admin láthatja és kezelheti', function (string $actor, bool $own, bool $allowed) {
    $user = User::factory()->{$actor}()->create();
    $staff = $own ? Staff::factory()->for($user)->create() : Staff::factory()->create();
    $appointment = Appointment::factory()->for($staff)->create();

    expect($user->can('view', $appointment))->toBe($allowed)
        ->and($user->can('update', $appointment))->toBe($allowed)
        ->and($user->can('viewCalendar', $staff))->toBe($allowed);
})->with([
    'munkatárs, saját' => ['staff', true, true],
    'munkatárs, másé' => ['staff', false, false],
    'admin, másé' => ['admin', false, true],
]);

test('más orvos vizitjének elutasítása 404-et ad, nem 403-at', function () {
    $user = User::factory()->staff()->create();
    Staff::factory()->for($user)->create();
    $appointment = Appointment::factory()->create();

    expect($user->can('view', $appointment))->toBeFalse()
        ->and(Gate::forUser($user)->inspect('view', $appointment)->status())->toBe(404);
});
