<?php

namespace Tests\Support;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceVisibility;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use App\Models\User;

/**
 * Az ATVETEL 03 napja (2027-01-13, szerda) a 02 gyáraival, kitalált adatokkal:
 * nyitvatartás és A műszakja hétfőtől péntekig 10–20; A-nál aznap online sáv 16–19, szünet 16:40–17:00,
 * a Kisműtétre szánt belső sáv 17–18, és egy függő Betegvizsgálat 18:00–18:20. Online sáv csak ott van, ahol a teszt közzéteszi.
 */
final class Atvetel03Day
{
    public const DATE = '2027-01-13';

    public function __construct(
        public Staff $staffA,
        public Service $vaccination,
        public Service $examination,
        public Service $control,
        public Service $surgery,
        public Service $medicinePurchase,
        public Appointment $pendingRequest,
    ) {}

    public static function create(): self
    {
        foreach (range(1, 5) as $weekday) {
            OpeningHour::factory()->create(['weekday' => $weekday, 'start_time' => '10:00', 'end_time' => '20:00']);
        }

        $category = Category::factory()->create(['name' => 'Rendelés']);
        $service = fn (string $name, int $duration, ServiceVisibility $visibility = ServiceVisibility::Public, ApprovalMode $mode = ApprovalMode::Auto): Service => Service::factory()->for($category)->create([
            'name' => $name,
            'duration_min' => $duration,
            'visibility' => $visibility,
            'approval_mode' => $mode,
        ]);

        $services = [
            'vaccination' => $service('Oltás', 10),
            'examination' => $service('Betegvizsgálat', 20, mode: ApprovalMode::Manual),
            'control' => $service('Kontroll', 30),
            'surgery' => $service('Kisműtét', 60, ServiceVisibility::Internal),
            'medicinePurchase' => $service('Gyógyszervásárlás', 5),
        ];
        // A jogosultság a már létező szolgáltatásokra szól, ezért a munkatárs utánuk jön.
        $day = new self(...[
            'staffA' => self::staff('dr. Minta Anna', User::factory()->staff()->create()),
            ...$services,
            'pendingRequest' => new Appointment,
        ]);

        $day->publishOnlineWindow(self::DATE, '16:00', '19:00');
        $block = ['staff_id' => $day->staffA->id, 'starts_on' => self::DATE];
        ScheduleBlock::factory()->break()->create([...$block, 'start_time' => '16:40', 'end_time' => '17:00']);
        ScheduleBlock::factory()->internalWindow($day->surgery)->create([...$block, 'start_time' => '17:00', 'end_time' => '18:00']);

        $day->pendingRequest = $day->book($day->examination, self::DATE.' 18:00', $day->staffA, pending: true);

        return $day;
    }

    /**
     * A második, minden szolgáltatásra jogosult munkatárs (B), A műszakjával, és aznap közzétett online sávval.
     */
    public function withSecondStaff(string $windowStart, string $windowEnd = '16:30'): Staff
    {
        $staffB = self::staff('dr. Próba Péter');
        $this->publishOnlineWindow(self::DATE, $windowStart, $windowEnd, $staffB);

        return $staffB;
    }

    /** Közzétett, egyszeri online sáv; alapból A-nál. */
    public function publishOnlineWindow(string $date, string $from, string $to, ?Staff $staff = null): ScheduleBlock
    {
        return ScheduleBlock::factory()->onlineWindow()->create([
            'staff_id' => ($staff ?? $this->staffA)->id,
            'starts_on' => $date,
            'start_time' => $from,
            'end_time' => $to,
        ]);
    }

    /** Vizit kitalált adatlappal; alapból visszaigazolt, A-nál. */
    public function book(Service $service, string $localStart, ?Staff $staff = null, bool $pending = false): Appointment
    {
        $factory = Appointment::factory()->for($staff ?? $this->staffA)->for($service)->at($localStart);
        $appointment = ($pending ? $factory->pending() : $factory)->create();
        BookingDetails::factory()->for($appointment)->create();

        return $appointment;
    }

    /** Hétfőtől péntekig 10–20 dolgozik, és minden szolgáltatásra jogosult. */
    private static function staff(string $name, ?User $user = null): Staff
    {
        $staff = Staff::factory()->create(['display_name' => $name, 'user_id' => $user?->id]);

        foreach (range(1, 5) as $weekday) {
            ShiftRule::factory()->for($staff)->create(['weekday' => $weekday]);
        }

        Service::all()->each(fn (Service $service) => $service->staff()->attach($staff));

        return $staff;
    }
}
