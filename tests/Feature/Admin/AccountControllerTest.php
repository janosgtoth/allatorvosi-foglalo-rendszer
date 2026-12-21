<?php

use App\Domains\Catalog\Service;
use App\Domains\Schedule\Room;
use App\Domains\Staff\Staff;
use App\Domains\Staff\StaffInvitation;
use App\Domains\Staff\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('a vendéget a bejelentkezésre küldi', function () {
    $this->get(route('admin.accounts.index'))->assertRedirect(route('login'));
});

it('a munkatársnak 403-at ad a fiókkezelésre', function (string $method, Closure $url) {
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->{$method}($url($staff), [])->assertForbidden();
})->with([
    'lista' => ['get', fn () => route('admin.accounts.index')],
    'létrehozás' => ['post', fn () => route('admin.accounts.store')],
    'módosítás' => ['patch', fn (User $user) => route('admin.accounts.update', $user)],
]);

it('az adminnak megjeleníti a fiókokat a foglalható profillal együtt', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Aladár']);
    $doctor = User::factory()->staff()->create(['name' => 'dr. Minta Anna']);
    $profile = Staff::factory()->for($doctor)->create(['display_name' => 'dr. Minta Anna']);

    $this->actingAs($admin)->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Accounts', shouldExist: true)
            ->where('accounts.0.role', 'admin')
            ->where('accounts.0.staffId', null)
            ->where('accounts.1.email', $doctor->email)
            ->where('accounts.1.role', 'staff')
            ->where('accounts.1.staffId', $profile->id)
            ->where('staff.0.displayName', 'dr. Minta Anna'));
});

it('új fiókot hoz létre szerepkörrel és magyar tárgyú meghívó levelet küld', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.accounts.store'), [
        'name' => 'Új Munkatárs',
        'email' => 'Uj.Munkatars@example.test',
        'role' => 'staff',
        'bookable' => false,
    ])->assertRedirect(route('admin.accounts.index'));

    $user = User::where('email', 'uj.munkatars@example.test')->sole();

    expect($user->hasRole(StaffRole::Staff))->toBeTrue()
        ->and($user->active)->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->staff)->toBeNull();

    Notification::assertSentTo($user, StaffInvitation::class, function (StaffInvitation $invitation) use ($user) {
        $mail = $invitation->toMail($user);

        return $mail->subject === 'Meghívó a rendelő munkatársi felületére'
            && str_contains($mail->actionUrl, '/reset-password/');
    });
});

it('kérésre foglalható profilt is készít az új fiókhoz', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.accounts.store'), [
        'name' => 'Próba Péter',
        'email' => 'proba.peter@example.test',
        'role' => 'staff',
        'bookable' => true,
        'display_name' => 'dr. Próba Péter',
    ]);

    expect(User::where('email', 'proba.peter@example.test')->sole()->staff->display_name)->toBe('dr. Próba Péter');
});

it('magyar hibaüzenetet ad foglalt e-mail-címre és hiányzó megjelenített névre', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'foglalt@example.test']);

    $this->actingAs($admin)->post(route('admin.accounts.store'), [
        'name' => 'Valaki',
        'email' => 'foglalt@example.test',
        'role' => 'staff',
        'bookable' => true,
    ])->assertSessionHasErrors([
        'email' => 'Az e-mail-cím már foglalt.',
        'display_name' => 'Adja meg, milyen néven jelenjen meg a naptárban!',
    ]);
});

it('módosítja a szerepkört, inaktiválja a fiókot és a foglalható profilt', function () {
    $admin = User::factory()->admin()->create();
    $doctor = User::factory()->staff()->create();
    Staff::factory()->for($doctor)->create();

    $this->actingAs($admin)->patch(route('admin.accounts.update', $doctor), [
        'name' => $doctor->name,
        'email' => $doctor->email,
        'role' => 'admin',
        'active' => false,
        'bookable' => false,
    ])->assertRedirect(route('admin.accounts.index'));

    $doctor->refresh();

    expect($doctor->active)->toBeFalse()
        ->and($doctor->hasRole(StaffRole::Admin))->toBeTrue()
        ->and($doctor->hasRole(StaffRole::Staff))->toBeFalse()
        ->and($doctor->staff->active)->toBeFalse();
});

it('az admin nem inaktiválhatja és nem fokozhatja le saját magát', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->patch(route('admin.accounts.update', $admin), [
        'name' => $admin->name,
        'email' => $admin->email,
        'role' => 'staff',
        'active' => false,
    ])->assertSessionHasErrors([
        'active' => 'Saját fiókját nem inaktiválhatja.',
        'role' => 'Saját admin szerepkörét nem veheti el.',
    ]);

    expect($admin->refresh()->active)->toBeTrue();
});

it('menti az alapértelmezett rendelőt, üresen null lesz, nem létezőre magyar hibát ad', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Aladár']);
    $doctor = User::factory()->staff()->create(['name' => 'dr. Minta Anna']);
    $profile = Staff::factory()->for($doctor)->create();
    $room = Room::factory()->create(['name' => '2. rendelő']);
    $payload = fn (?int $roomId) => [
        'name' => $doctor->name,
        'email' => $doctor->email,
        'role' => 'staff',
        'active' => true,
        'bookable' => true,
        'display_name' => $profile->display_name,
        'default_room_id' => $roomId,
    ];

    $this->actingAs($admin)->patch(route('admin.accounts.update', $doctor), $payload($room->id))
        ->assertRedirect(route('admin.accounts.index'));
    expect($profile->refresh()->default_room_id)->toBe($room->id);

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accounts.1.defaultRoomId', $room->id)
            ->where('rooms.0.name', '2. rendelő'));

    $this->patch(route('admin.accounts.update', $doctor), $payload($room->id + 99))
        ->assertSessionHasErrors(['default_room_id' => 'Ez a rendelő már nem létezik. Töltse be újra az oldalt.']);
    expect($profile->refresh()->default_room_id)->toBe($room->id);

    $this->patch(route('admin.accounts.update', $doctor), $payload(null))->assertSessionHasNoErrors();
    expect($profile->refresh()->default_room_id)->toBeNull();
});

it('munkatárs más profiljának rendelőjét nem mentheti', function () {
    $doctor = User::factory()->staff()->create();
    $other = User::factory()->staff()->create();
    $profile = Staff::factory()->for($other)->create();

    $this->actingAs($doctor)->patch(route('admin.accounts.update', $other), [
        'name' => $other->name,
        'email' => $other->email,
        'role' => 'staff',
        'active' => true,
        'bookable' => true,
        'display_name' => $profile->display_name,
        'default_room_id' => Room::factory()->create()->id,
    ])->assertForbidden();

    expect($profile->refresh()->default_room_id)->toBeNull();
});

it('az alapértelmezett vizittípus csak a munkatárs által végzett szolgáltatás lehet, üresen null', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Aladár']);
    $doctor = User::factory()->staff()->create(['name' => 'dr. Minta Anna']);
    $profile = Staff::factory()->for($doctor)->create();
    $own = Service::factory()->create();
    $own->staff()->attach($profile);
    $foreign = Service::factory()->create();
    $payload = fn (?int $serviceId) => [
        'name' => $doctor->name,
        'email' => $doctor->email,
        'role' => 'staff',
        'active' => true,
        'bookable' => true,
        'display_name' => $profile->display_name,
        'default_service_id' => $serviceId,
    ];

    $this->actingAs($admin)->patch(route('admin.accounts.update', $doctor), $payload($foreign->id))
        ->assertSessionHasErrors(['default_service_id' => 'Ezt a vizittípust a munkatárs nem végzi.']);
    expect($profile->refresh()->default_service_id)->toBeNull();

    $this->patch(route('admin.accounts.update', $doctor), $payload($own->id))->assertSessionHasNoErrors();
    expect($profile->refresh()->default_service_id)->toBe($own->id);

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accounts.1.defaultServiceId', $own->id)
            ->has('staff.0.services', 1)
            ->where('staff.0.services.0.id', $own->id));

    $this->patch(route('admin.accounts.update', $doctor), $payload(null))->assertSessionHasNoErrors();
    expect($profile->refresh()->default_service_id)->toBeNull();
});
