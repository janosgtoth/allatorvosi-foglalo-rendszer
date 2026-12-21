<?php

namespace Database\Seeders\E2e;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Staff\StaffRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Az ATVETEL 02 böngészős próbája (katalógus és beosztás), kitalált adatokkal: egy admin, A munkatárs belépéssel
 * (minden nap 8–20 műszak, egy szolgáltatás), B munkatárs műszak nélkül, a rendelő minden nap 8–20 nyitva,
 * és egy függő vizit A-nál holnap 10:00-kor. A jelszavak futásonként véletlenek, csak a visszaadott tömbben vannak.
 */
class Atvetel02Scenario extends Seeder
{
    /**
     * @return array{admin: array{email: string, password: string}, staff: array{a: array{email: string, password: string, name: string}, b: array{name: string}}, tomorrow: string}
     */
    public function run(): array
    {
        (new RolesAndPermissionsSeeder)->run();

        foreach (range(1, 7) as $weekday) {
            OpeningHour::create(['weekday' => $weekday, 'start_time' => '08:00', 'end_time' => '20:00']);
        }

        $adminLogin = $this->account('E2E Admin', 'e2e-admin@example.test', StaffRole::Admin)[1];
        [$userA, $loginA] = $this->account('dr. Próba Anna', 'e2e-orvos-a@example.test', StaffRole::Staff);
        $staffA = $userA->staff()->create(['display_name' => 'dr. Próba Anna']);
        [$userB] = $this->account('dr. Teszt Béla', 'e2e-orvos-b@example.test', StaffRole::Staff);
        $userB->staff()->create(['display_name' => 'dr. Teszt Béla']);

        foreach (range(1, 7) as $weekday) {
            ShiftRule::create(['staff_id' => $staffA->id, 'weekday' => $weekday, 'parity' => WeekParity::Every, 'start_time' => '08:00', 'end_time' => '20:00']);
        }

        $service = Service::factory()->for(Category::create(['name' => 'E2E-rendelés']))->create(['name' => 'Próbavizsgálat', 'duration_min' => 20]);
        $service->staff()->attach($staffA);

        $tomorrow = CarbonImmutable::tomorrow(config('clinic.timezone'))->toDateString();
        $appointment = Appointment::factory()->pending()->for($staffA)->for($service)->at("{$tomorrow} 10:00")->create();
        BookingDetails::factory()->for($appointment)->create([
            'owner_name' => 'Próba Gazdi',
            'pet_name' => 'Bodri',
            'email' => 'e2e-gazdi@example.test',
        ]);

        return [
            'admin' => $adminLogin,
            'staff' => ['a' => [...$loginA, 'name' => 'dr. Próba Anna'], 'b' => ['name' => 'dr. Teszt Béla']],
            'tomorrow' => $tomorrow,
        ];
    }

    /**
     * Ellenőrzött e-mail-című fiók a szerepkörrel; a jelszó futásonként véletlen (a WaitingRoomScenario mintája).
     *
     * @return array{User, array{email: string, password: string}}
     */
    private function account(string $name, string $email, StaffRole $role): array
    {
        $password = Str::password(24, symbols: false);
        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole($role);

        return [$user, ['email' => $email, 'password' => $password]];
    }
}
