<?php

use App\Domains\Staff\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('az admin a napi nézetben megkapja az Admin link jogát', function () {
    $admin = User::factory()->admin()->create();
    Staff::factory()->for($admin)->create();

    $this->actingAs($admin)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.canViewAdmin', true)->etc());
});

it('orvos és vendég nem kap Admin linket', function () {
    $doctor = User::factory()->staff()->create();
    Staff::factory()->for($doctor)->create();

    $this->actingAs($doctor)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.canViewAdmin', false)->etc());

    auth()->logout();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.canViewAdmin', false)->etc());
});
