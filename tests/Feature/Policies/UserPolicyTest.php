<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('fiókot csak az admin kezelhet', function (string $state, bool $allowed) {
    $actor = User::factory()->{$state}()->create();
    $other = User::factory()->create();

    expect($actor->can('viewAny', User::class))->toBe($allowed)
        ->and($actor->can('create', User::class))->toBe($allowed)
        ->and($actor->can('update', $other))->toBe($allowed);
})->with([
    'admin' => ['admin', true],
    'munkatárs' => ['staff', false],
]);
