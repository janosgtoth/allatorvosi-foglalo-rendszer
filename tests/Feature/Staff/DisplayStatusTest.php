<?php

use App\Domains\Operations\Device;
use App\Domains\Staff\Capability;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 16:10', 'Europe/Budapest'));
    $this->doctor = User::factory()->staff()->create();
    Staff::factory()->for($this->doctor)->create();
});

it('jelzi, ha nincs párosított kijelző: a visszavont, a párosításra váró és a sorszámkiadó nem számít', function () {
    Device::factory()->display()->revoked()->create();
    Device::factory()->display()->create(['paired_at' => null, 'token_hash' => null]);
    Device::factory()->create();

    $this->actingAs($this->doctor)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('displayStatus', ['paired' => false, 'lastSeenAt' => null]));
});

it('a párosított kijelző utolsó jelentkezését adja', function (string $lastSeen) {
    Device::factory()->display()->revoked()->create(['last_seen_at' => now()]);
    Device::factory()->display()->create(['last_seen_at' => CarbonImmutable::parse($lastSeen, 'Europe/Budapest')]);

    $this->actingAs($this->doctor)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('displayStatus', ['paired' => true, 'lastSeenAt' => CarbonImmutable::parse($lastSeen, 'Europe/Budapest')->toIso8601String()]));
})->with([
    'friss' => '2027-01-13 16:09:50',
    '2 percnél régebbi' => '2027-01-13 16:05:00',
]);

it('a részleges újraolvasás a visszavonás után friss állapotot ad', function () {
    $display = Device::factory()->display()->create();

    $this->actingAs($this->doctor)->get(route('staff.day'))
        ->assertInertia(function (Assert $page) use ($display) {
            $page->where('displayStatus.paired', true);
            $display->forceFill(['revoked_at' => now()])->save();

            // A Naptar/reload-day.ts `only` listájából.
            $page->reloadOnly(['queue', 'displayStatus'], fn (Assert $reload) => $reload
                ->where('displayStatus', ['paired' => false, 'lastSeenAt' => null]));
        });
});

it('behívási jog nélkül nem kap kijelzőállapotot', function () {
    Device::factory()->display()->create();
    // Mindkét szerepkörnek van behívási joga: ez a fiók csak a saját naptárát láthatja.
    $calendarOnly = User::factory()->create();
    $calendarOnly->givePermissionTo(Capability::AppointmentsViewOwn->value);
    Staff::factory()->for($calendarOnly)->create();

    $this->actingAs($calendarOnly)->get(route('staff.day'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('displayStatus', null));
});
