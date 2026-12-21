<?php

namespace Database\Seeders\E2e;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Service;
use App\Domains\Notifications\MailKind;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Notifications\OutboxStatus;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Staff\Staff;
use App\Domains\Staff\StaffRole;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InitialCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Az ATVETEL 04 E2E-forgatókönyve, kitalált adatokkal. Egy admin és két munkatárs (A, B) van, a jelszavuk futásonként
 * véletlen. Az induló katalógusból egy automatikus (Betegvizsgálat) és egy kézi (Oltás) szolgáltatás mindkettőjüknél
 * foglalható. A hét minden napján egész napos a nyitvatartás, a műszak és az online sáv, így a próba a futás órájától
 * függetlenül talál szabad időpontot. Vizitek: A-nál két visszaigazolt, most + 5 és most + 60 perckor, levéllel.
 * A-nál két függő kérelem is van mára (+ 90 és + 120 perc), a napi nézet elbírálásához (04/16).
 * B-nél egy függő kérelem holnapra, és B ma egész nap szabadságon van. B holnapi visszaigazolt vizitjének levele
 * „sikertelen” (hibás cím), az Admin › Levélhibák címjavításához (04/16).
 * A címekben futásonként egyedi runId van, hogy a Mailpitben csak a futás saját levelei látsszanak.
 */
class Atvetel04Scenario extends Seeder
{
    /**
     * @return array{runId: string, admin: array{email: string, password: string}, staff: array{a: array{email: string, password: string, name: string}, b: array{email: string, password: string, name: string}}, services: array{automatic: string, manual: string}, appointments: array{arrivable: array{email: string, petName: string, note: string, arrivalUrl: string}, tooEarly: array{email: string, petName: string, note: string, arrivalUrl: string}, pending: array{email: string, petName: string}, approve: array{email: string, petName: string}, reject: array{email: string, petName: string}, failedMail: array{email: string, petName: string}}}
     */
    public function run(): array
    {
        $runId = Str::lower(Str::random(8));
        $today = CarbonImmutable::today(config('clinic.timezone'));

        (new RolesAndPermissionsSeeder)->run();
        (new InitialCatalogSeeder)->run();

        foreach (range(1, 7) as $weekday) {
            OpeningHour::create(['weekday' => $weekday, 'start_time' => '00:00', 'end_time' => '24:00']);
        }

        $automatic = Service::where('name', 'Betegvizsgálat')->sole();
        $automatic->update(['approval_mode' => ApprovalMode::Auto]);
        $manual = Service::where('name', 'Oltás')->sole();

        [, $adminLogin] = $this->account('E2E Admin', "e2e-admin-{$runId}@example.test", StaffRole::Admin);
        [$staffA, $loginA] = $this->bookableStaff('dr. Próba Anna', "e2e-orvos-a-{$runId}@example.test", [$automatic, $manual], $today);
        [$staffB, $loginB] = $this->bookableStaff('dr. Teszt Béla', "e2e-orvos-b-{$runId}@example.test", [$automatic, $manual], $today);

        ScheduleBlock::factory()->leave()->create(['staff_id' => $staffB->id, 'starts_on' => $today]);

        // shortcut: este kb. 21:30-tól dr. Próba Annánál a mai napra nem marad nyilvános kezdés (az 1 órás előfoglalás és az alábbi
        // vizitek miatt), 21:55 után a „+120 perc” kérelem holnapra esik; az Atvetel04-próbák ezért 21:30 és éjfél között nem futtathatók.
        $now = CarbonImmutable::now(config('clinic.timezone'))->startOfMinute();
        $arrivable = $this->confirmed($staffA, $automatic, $now->addMinutes(5), "gazdi-{$runId}-1@example.test", 'Bodri');
        $tooEarly = $this->confirmed($staffA, $automatic, $now->addMinutes(60), "gazdi-{$runId}-2@example.test", 'Cirmi');

        $pending = Appointment::factory()->pending()->for($staffB)->for($manual)
            ->create(['starts_at' => $today->addDay()->setTime(10, 0)]);
        BookingDetails::factory()->for($pending)->create(['owner_name' => 'Próba Kérelmező', 'pet_name' => 'Morzsi', 'email' => "gazdi-{$runId}-3@example.test"]);

        $approve = $this->request($staffA, $manual, $now->addMinutes(90), "gazdi-{$runId}-4@example.test", 'Pöttyös');
        $reject = $this->request($staffA, $manual, $now->addMinutes(120), "gazdi-{$runId}-5@example.test", 'Gombóc');
        $failedMail = $this->failedMail($staffB, $automatic, $today->addDay()->setTime(11, 0), "gazdi-{$runId}-6-hibas@example.test", 'Füles');

        return [
            'runId' => $runId,
            'admin' => $adminLogin,
            'staff' => ['a' => $loginA, 'b' => $loginB],
            'services' => ['automatic' => $automatic->name, 'manual' => $manual->name],
            'appointments' => [
                'arrivable' => $arrivable,
                'tooEarly' => $tooEarly,
                'pending' => ['email' => "gazdi-{$runId}-3@example.test", 'petName' => 'Morzsi'],
                'approve' => $approve,
                'reject' => $reject,
                'failedMail' => $failedMail,
            ],
        ];
    }

    /**
     * Visszaigazolt vizit reserved jeggyel, ahogy a 03 írja: az AppointmentChanged a tranzakcióban veszi fel a levelet
     * a kimenőbe, a véglegesítés után a (sync) queue elküldi a Mailpitbe. Óraállítás nincs, ezért nem a BookAppointment
     * írja: a „most + 5 perc” nem esik a kezdési rácsra. A panasz (note) az adatvédelmi próbához kell: a gazdi oldalain
     * nem jelenhet meg.
     *
     * @return array{email: string, petName: string, note: string, arrivalUrl: string}
     */
    private function confirmed(Staff $staff, Service $service, CarbonImmutable $startsAt, string $email, string $petName): array
    {
        $note = "Titkos panasz: {$petName} sántít";
        $appointment = DB::transaction(function () use ($staff, $service, $startsAt, $email, $petName, $note): Appointment {
            $appointment = Appointment::factory()->for($staff)->for($service)->create(['starts_at' => $startsAt]);
            BookingDetails::factory()->for($appointment)->create(['owner_name' => 'Próba Gazdi', 'pet_name' => $petName, 'email' => $email, 'optional_note' => $note]);
            app(TicketIssuer::class)->reserveForAppointment($appointment);
            event(new AppointmentChanged($appointment, AppointmentChange::Confirmed));

            return $appointment;
        });

        return ['email' => $email, 'petName' => $petName, 'note' => $note, 'arrivalUrl' => ArrivalLink::url($appointment->refresh())];
    }

    /**
     * Függő kérelem levél nélkül (az átvételi levél nem kell a próbához).
     *
     * @return array{email: string, petName: string}
     */
    private function request(Staff $staff, Service $service, CarbonImmutable $startsAt, string $email, string $petName): array
    {
        $appointment = Appointment::factory()->pending()->for($staff)->for($service)->create(['starts_at' => $startsAt]);
        BookingDetails::factory()->for($appointment)->create(['owner_name' => 'Próba Kérelmező', 'pet_name' => $petName, 'email' => $email]);

        return ['email' => $email, 'petName' => $petName];
    }

    /**
     * Visszaigazolt vizit, amelynek visszaigazoló levele a próbálkozások után „sikertelen” lett. A Mailpit minden címet
     * elfogad, ezért a hibát itt az állapot adja; a valódi hibaágat a Pest igazolja (MailFailures, 04/04).
     *
     * @return array{email: string, petName: string}
     */
    private function failedMail(Staff $staff, Service $service, CarbonImmutable $startsAt, string $email, string $petName): array
    {
        $appointment = Appointment::factory()->for($staff)->for($service)->create(['starts_at' => $startsAt]);
        BookingDetails::factory()->for($appointment)->create(['owner_name' => 'Próba Gazdi', 'pet_name' => $petName, 'email' => $email]);
        app(TicketIssuer::class)->reserveForAppointment($appointment);
        OutboxMail::create([
            'appointment_id' => $appointment->id,
            'kind' => MailKind::Confirmation,
            'appointment_revision' => $appointment->refresh()->revision,
            'status' => OutboxStatus::Failed,
            'attempts' => 8,
            'last_error' => 'Az SMTP-kiszolgáló elutasította a címzettet (550).',
            'last_attempt_at' => now(),
        ]);

        return ['email' => $email, 'petName' => $petName];
    }

    /**
     * Munkatárs a szolgáltatásokra jogosultan, a hét minden napján egész napos műszakkal és heti ismétlődő online sávval.
     *
     * @param  list<Service>  $services
     * @return array{Staff, array{email: string, password: string, name: string}}
     */
    private function bookableStaff(string $name, string $email, array $services, CarbonImmutable $today): array
    {
        [$user, $login] = $this->account($name, $email, StaffRole::Staff);
        $staff = $user->staff()->create(['display_name' => $name]);

        foreach (range(0, 6) as $offset) {
            ShiftRule::create(['staff_id' => $staff->id, 'weekday' => $offset + 1, 'parity' => WeekParity::Every, 'start_time' => '00:00', 'end_time' => '24:00']);
            ScheduleBlock::factory()->onlineWindow()->recurring()->create([
                'staff_id' => $staff->id,
                'starts_on' => $today->addDays($offset),
                'start_time' => '00:00',
                'end_time' => '24:00',
            ]);
        }

        foreach ($services as $service) {
            $service->staff()->attach($staff);
        }

        return [$staff, [...$login, 'name' => $name]];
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
