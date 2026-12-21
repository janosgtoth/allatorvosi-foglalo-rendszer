<?php

namespace Database\Seeders\E2e;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Operations\DevicePairing;
use App\Domains\Operations\DeviceProfile;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Staff\Staff;
use App\Domains\Staff\StaffRole;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A váróterem E2E-forgatókönyve (ATVETEL 05), kitalált adatokkal: egy admin, két foglalható munkatárs (A, B)
 * egy-egy szolgáltatással, a hét minden napján egész napos nyitvatartás és műszak, egy mai visszaigazolt vizit
 * A-nál reserved jeggyel (kezdés most + 5 perc, az érkezési ablakon belül), és a két tablet párosítókódja.
 * A jelszavak futásonként véletlenek, csak a visszaadott tömbben szerepelnek.
 */
class WaitingRoomScenario extends Seeder
{
    /**
     * @return array{admin: array{email: string, password: string}, staff: array{a: array{email: string, password: string, name: string}, b: array{email: string, password: string, name: string}}, devices: array{kiosk: string, display: string}, arrivalUrl: string}
     */
    public function run(): array
    {
        (new RolesAndPermissionsSeeder)->run();

        foreach (range(1, 7) as $weekday) {
            OpeningHour::create(['weekday' => $weekday, 'start_time' => '00:00', 'end_time' => '24:00']);
        }

        [$admin, $adminLogin] = $this->account('E2E Admin', 'e2e-admin@example.test', StaffRole::Admin);
        $category = Category::create(['name' => 'E2E-rendelés']);
        $staffA = $this->bookableStaff('dr. Próba Anna', 'e2e-orvos-a@example.test', $category, 'Próbavizsgálat A');
        $staffB = $this->bookableStaff('dr. Teszt Béla', 'e2e-orvos-b@example.test', $category, 'Próbavizsgálat B');

        // shortcut: 23:55 után a vizit már holnapra esik; a forgatókönyv éjfél körül nem futtatható.
        $appointment = Appointment::factory()
            ->for($staffA['staff'])
            ->for($staffA['service'])
            ->create(['starts_at' => CarbonImmutable::now(config('clinic.timezone'))->startOfMinute()->addMinutes(5)]);
        BookingDetails::factory()->for($appointment)->create([
            'owner_name' => 'Próba Gazdi',
            'pet_name' => 'Bodri',
            'email' => 'e2e-gazdi@example.test',
        ]);
        app(TicketIssuer::class)->reserveForAppointment($appointment);

        $pairing = app(DevicePairing::class);

        return [
            'admin' => $adminLogin,
            'staff' => ['a' => $staffA['login'], 'b' => $staffB['login']],
            'devices' => [
                'kiosk' => $pairing->start(DeviceProfile::Kiosk, $admin)['code'],
                'display' => $pairing->start(DeviceProfile::Display, $admin)['code'],
            ],
            'arrivalUrl' => ArrivalLink::url($appointment->refresh()),
        ];
    }

    /**
     * Munkatársi fiók foglalható profillal, egész napos műszakkal a hét minden napján és egy saját szolgáltatással.
     *
     * @return array{staff: Staff, service: Service, login: array{email: string, password: string, name: string}}
     */
    private function bookableStaff(string $name, string $email, Category $category, string $serviceName): array
    {
        [$user, $login] = $this->account($name, $email, StaffRole::Staff);
        $staff = $user->staff()->create(['display_name' => $name]);

        foreach (range(1, 7) as $weekday) {
            ShiftRule::create(['staff_id' => $staff->id, 'weekday' => $weekday, 'parity' => WeekParity::Every, 'start_time' => '00:00', 'end_time' => '24:00']);
        }

        $service = Service::factory()->for($category)->create(['name' => $serviceName, 'duration_min' => 20]);
        $service->staff()->attach($staff);

        return ['staff' => $staff, 'service' => $service, 'login' => [...$login, 'name' => $name]];
    }

    /**
     * Ellenőrzött e-mail-című fiók a szerepkörrel; a jelszó futásonként véletlen.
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
