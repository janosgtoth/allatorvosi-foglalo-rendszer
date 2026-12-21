<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

it('inaktív fiókkal nem enged belépni, és ugyanazt mondja, mint hibás jelszónál', function () {
    $user = User::factory()->staff()->inactive()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Hibás e-mail-cím vagy jelszó.']);

    $this->assertGuest();
});

it('az inaktivált fiók meglévő munkamenetét lezárja', function () {
    $user = User::factory()->staff()->inactive()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'A fiókja inaktív. Kérjük, forduljon a rendelő vezetőjéhez.']);

    $this->assertGuest();
});

it('a meghívó linkjével beállított jelszó megerősíti az e-mail-címet', function () {
    $user = User::factory()->staff()->unverified()->create();

    $this->post(route('password.update'), [
        'token' => Password::broker()->createToken($user),
        'email' => $user->email,
        'password' => 'uj-hosszu-jelszo-1',
        'password_confirmation' => 'uj-hosszu-jelszo-1',
    ])->assertSessionHasNoErrors();

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
});
