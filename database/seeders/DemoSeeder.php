<?php

namespace Database\Seeders;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentSource;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Species;
use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceVisibility;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Room;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Staff\Staff;
use App\Domains\Staff\StaffRole;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Kitalált demóadat, csak kézzel: php artisan db:seed --class=DemoSeeder. Élesben nem fut.
 * Jelszó nincs: a demófiókokhoz a bejelentkezési oldalon kérhető jelszó-beállító link, a levél a Mailpitbe megy.
 * Többször futtatva sem duplikál. A katalógus az induló katalógusra (InitialCatalogSeeder) épül,
 * kiegészítve a felület demójának (resources/js/demo/clinic.ts) elemeivel. A beosztás kitalált (schedule()).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('A demóadat élesben nem tölthető be.');

            return;
        }

        $this->call([RolesAndPermissionsSeeder::class, InitialCatalogSeeder::class]);

        $minta = $this->staffAccount('dr. Minta Anna', 'minta.anna@example.test', 'dr. Minta Anna');
        $proba = $this->staffAccount('dr. Próba Péter', 'proba.peter@example.test', 'dr. Próba Péter');

        // Rendelők: a behívás célállomásai, orvosonként alapértelmezettel (a kézi átállítást nem írja felül).
        $rooms = collect(['1. rendelő', '2. rendelő'])->map(fn (string $name): Room => Room::firstOrCreate(['name' => $name]));
        $minta?->update(['default_room_id' => $minta->default_room_id ?? $rooms[0]->id]);
        $proba?->update(['default_room_id' => $proba->default_room_id ?? $rooms[1]->id]);

        // Az induló katalógus elemei: a demó csak a jóváhagyási módot és a munkatársakat állítja rajtuk.
        $short = $this->category('Rövid beavatkozások', 1);
        $exams = $this->category('Vizsgálatok', 2);
        $longer = $this->category('Hosszabb beavatkozások', 3);
        $errands = $this->category('Rövid ügyintézés', 4);

        $vaccination = $this->service($short, 'Oltás', 10, ApprovalMode::Auto, [$minta, $proba], 1);
        $clawTrim = $this->service($short, 'Karomvágás', 10, ApprovalMode::Auto, [$minta, $proba], 2);
        $examination = $this->service($exams, 'Betegvizsgálat', 20, ApprovalMode::Manual, [$minta, $proba], 1);
        $this->service($longer, 'Hosszabb beavatkozás', 30, ApprovalMode::Manual, [$minta, $proba], 1);
        $this->service($errands, 'Gyógyszervásárlás', 5, ApprovalMode::Manual, [$minta, $proba], 1);
        $this->service($errands, 'Székletminta leadása', 5, ApprovalMode::Manual, [$minta, $proba], 2);

        // A demó saját elemei.
        $controls = $this->category('Kontrollok', 2, $exams);
        $specialist = $this->category('Szakvizsgálatok', 3, $exams, active: false);
        $procedures = $this->category('Beavatkozások', 5);

        $this->service($controls, 'Kontroll', 30, ApprovalMode::Auto, [$minta], 1);
        $this->service($specialist, 'Bőrgyógyászati vizsgálat', 20, ApprovalMode::Manual, [$proba], 1);
        $surgery = $this->service($procedures, 'Kisműtét', 60, ApprovalMode::Auto, [$minta], 1, ServiceVisibility::Internal);

        $day = CarbonImmutable::now('Europe/Budapest')->nextWeekday()->startOfDay();

        $this->schedule($minta, $proba, $surgery, $day);

        if (! Appointment::exists()) {
            $this->book($minta, $vaccination, $day->setTime(16, 0), AppointmentStatus::Confirmed, ['Kovács Kitalált', 'Bodri', Species::Dog], 'K7M4');
            $this->book($minta, $examination, $day->setTime(16, 20), AppointmentStatus::Pending, ['Szabó Próba', 'Cirmi', Species::Cat], null);
            $this->book($minta, $surgery, $day->setTime(17, 0), AppointmentStatus::Confirmed, ['Tóth Minta', 'Mogyoró', Species::Rabbit], 'P5R2', AppointmentSource::Staff);
            $this->book($proba, $clawTrim, $day->setTime(16, 0), AppointmentStatus::Confirmed, ['Nagy Demó', 'Füles', null], 'T3VX');
        }

        $this->command?->info('Demófiókok: minta.anna@example.test, proba.peter@example.test. Jelszót az „Elfelejtette a jelszavát?” linkkel kérhet; a levél a Mailpitben jelenik meg.');
        $this->command?->info('A betöltött beosztás (nyitvatartás, műszakok, sávok) kitalált demó, nem a rendelő valódi beosztása.');
    }

    /**
     * Kitalált demóbeosztás. Nyitvatartás H–P 10–20, Szo 10–12, V 18–20. dr. Minta Anna H–P 10–20, páratlan héten
     * Szo 10–12; dr. Próba Péter páratlan héten H–P 12–20, páros héten 14–20. Hétköznap mindkettőjüknek közzétett
     * online sáv 16–20; dr. Minta Annánál szünet 16:40–17:00 és a Kisműtét belső sávja 17–18. A dátumos bejegyzések
     * a demófoglalások hete utáni két hétben vannak, így a foglalások napjára nem esnek.
     * Természetes kulcs: a nap, a munkatárs és a paritás, illetve a bejegyzés típusa, munkatársa és megjegyzése.
     */
    private function schedule(?Staff $minta, ?Staff $proba, Service $surgery, CarbonImmutable $bookingDay): void
    {
        foreach (array_fill(1, 5, ['10:00', '20:00']) + [6 => ['10:00', '12:00'], 7 => ['18:00', '20:00']] as $weekday => [$start, $end]) {
            OpeningHour::updateOrCreate(['weekday' => $weekday], ['start_time' => $start, 'end_time' => $end]);
        }

        $this->shiftRule($minta, 6, WeekParity::Odd, '10:00', '12:00');

        $monday = $bookingDay->startOfWeek(CarbonInterface::MONDAY);

        foreach (['hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek'] as $offset => $dayName) {
            $this->shiftRule($minta, $offset + 1, WeekParity::Every, '10:00', '20:00');
            $this->shiftRule($proba, $offset + 1, WeekParity::Odd, '12:00', '20:00');
            $this->shiftRule($proba, $offset + 1, WeekParity::Even, '14:00', '20:00');

            $weekly = ['starts_on' => $monday->addDays($offset), 'recurring' => true];
            $this->block(ScheduleBlockKind::OnlineWindow, $minta, "Demó: online sáv, {$dayName}", $weekly + ['start_time' => '16:00', 'end_time' => '20:00']);
            $this->block(ScheduleBlockKind::OnlineWindow, $proba, "Demó: online sáv, {$dayName}", $weekly + ['start_time' => '16:00', 'end_time' => '20:00']);
            $this->block(ScheduleBlockKind::Break, $minta, "Demó: szünet, {$dayName}", $weekly + ['start_time' => '16:40', 'end_time' => '17:00']);
            $this->block(ScheduleBlockKind::InternalWindow, $minta, "Demó: Kisműtét-sáv, {$dayName}", $weekly + [
                'start_time' => '17:00', 'end_time' => '18:00', 'target_service_id' => $surgery->id,
            ]);
        }

        $nextMonday = $monday->addWeek();

        $this->block(ScheduleBlockKind::OnlineWindow, $minta, 'Demó: szombati online sáv (tervezet)', [
            'starts_on' => $nextMonday->addDays(5), 'start_time' => '10:00', 'end_time' => '12:00', 'published_at' => null,
        ]);
        $this->block(ScheduleBlockKind::ShiftOverride, $minta, 'Demó: egyedi műszak', [
            'starts_on' => $nextMonday->addDay(), 'start_time' => '12:00', 'end_time' => '18:00',
        ]);
        $this->block(ScheduleBlockKind::Leave, $proba, 'Demó: szabadság', [
            'starts_on' => $nextMonday->addDays(2), 'ends_on' => $nextMonday->addDays(4),
        ]);
        // Kétnapos „ünnepnapi” zárás (szerda–csütörtök): a gazdi főoldalán a közelgő eltérések között látszik (demó-visszajelzés 12).
        $this->block(ScheduleBlockKind::Closure, null, 'Demó: egész napos zárás', [
            'starts_on' => $nextMonday->addDays(9), 'ends_on' => $nextMonday->addDays(10),
        ]);
        $this->block(ScheduleBlockKind::OpeningOverride, null, 'Demó: rövidített nyitvatartás', [
            'starts_on' => $nextMonday->addDays(11), 'start_time' => '10:00', 'end_time' => '16:00',
        ]);
    }

    private function shiftRule(?Staff $staff, int $weekday, WeekParity $parity, string $start, string $end): void
    {
        ShiftRule::updateOrCreate(
            ['staff_id' => $staff?->id, 'weekday' => $weekday, 'parity' => $parity],
            ['start_time' => $start, 'end_time' => $end],
        );
    }

    /**
     * @param  array{starts_on: CarbonImmutable, ends_on?: CarbonImmutable, start_time?: string, end_time?: string, recurring?: bool, target_service_id?: int, published_at?: null}  $attributes
     */
    private function block(ScheduleBlockKind $kind, ?Staff $staff, string $note, array $attributes): void
    {
        $attributes += ['ends_on' => $attributes['starts_on'], 'published_at' => now()];

        ScheduleBlock::updateOrCreate(
            ['kind' => $kind, 'staff_id' => $staff?->id, 'note' => $note],
            ['starts_on' => $attributes['starts_on']->toDateString(), 'ends_on' => $attributes['ends_on']->toDateString()] + $attributes,
        );
    }

    private function staffAccount(string $name, string $email, ?string $displayName): ?Staff
    {
        $user = User::firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->forceFill(['name' => $name, 'password' => Str::password(64), 'email_verified_at' => now()])->save();
        }

        $user->syncRoles([StaffRole::Staff]);

        return $displayName === null ? null : $user->staff()->updateOrCreate([], ['display_name' => $displayName]);
    }

    private function category(string $name, int $sortOrder, ?Category $parent = null, bool $active = true): Category
    {
        return Category::updateOrCreate(
            ['name' => $name, 'parent_id' => $parent?->id],
            ['sort_order' => $sortOrder, 'active' => $active],
        );
    }

    /**
     * @param  list<Staff|null>  $staff
     */
    private function service(
        Category $category,
        string $name,
        int $minutes,
        ApprovalMode $approvalMode,
        array $staff,
        int $sortOrder,
        ServiceVisibility $visibility = ServiceVisibility::Public,
    ): Service {
        $service = Service::updateOrCreate(
            ['category_id' => $category->id, 'name' => $name],
            ['duration_min' => $minutes, 'approval_mode' => $approvalMode, 'visibility' => $visibility, 'sort_order' => $sortOrder],
        );
        $service->staff()->sync(collect($staff)->filter()->pluck('id'));

        return $service;
    }

    /**
     * @param  array{0: string, 1: string, 2: Species|null}  $owner  gazdi neve, kisállat neve, faj (null: visszatérő)
     */
    private function book(
        ?Staff $staff,
        Service $service,
        CarbonImmutable $startsAt,
        AppointmentStatus $status,
        array $owner,
        ?string $code,
        AppointmentSource $source = AppointmentSource::Online,
    ): void {
        $appointment = Appointment::create([
            'staff_id' => $staff?->id,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'duration_min' => $service->duration_min,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes($service->duration_min),
            'status' => $status,
            'source' => $source,
        ]);

        [$ownerName, $petName, $species] = $owner;

        $appointment->details()->create([
            'owner_name' => $ownerName,
            'pet_name' => $petName,
            'returning' => $species === null,
            'species' => $species,
            'email' => Str::slug($petName).'.gazdi@example.test',
        ]);

        if ($code !== null) {
            $appointment->tickets()->create([
                'service_date' => $startsAt->toDateString(),
                'code' => $code,
                'source' => TicketSource::Appointment,
                'status' => TicketStatus::Reserved,
            ]);
        }
    }
}
