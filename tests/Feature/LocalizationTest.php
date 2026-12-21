<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('magyar hibaüzenetet ad hibás jelszóval történő bejelentkezésre', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'rossz-jelszo-123'])
        ->assertSessionHasErrors(['email' => 'Hibás e-mail-cím vagy jelszó.']);

    $this->assertGuest();
});

it('magyar validációs üzenetet ad hiányzó kötelező mezőre', function () {
    $this->post(route('login.store'), ['email' => '', 'password' => ''])
        ->assertSessionHasErrors([
            'email' => 'Az e-mail-cím megadása kötelező.',
            'password' => 'A jelszó megadása kötelező.',
        ]);
});

it('nem kínál nyilvános regisztrációt', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
});

it('magyar hibaoldalt ad nem létező címre 404-es kóddal', function () {
    $this->get('/nincs-ilyen-oldal')
        ->assertNotFound()
        ->assertSee('Az oldal nem található')
        ->assertSee(config('clinic.phone'));
});
