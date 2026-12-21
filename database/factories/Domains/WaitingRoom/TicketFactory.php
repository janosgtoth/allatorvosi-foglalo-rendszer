<?php

namespace Database\Factories\Domains\WaitingRoom;

use App\Domains\Appointments\Species;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    /**
     * Ma, a sorszámkiadóról kért, várakozó jegy.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_id' => null,
            'service_date' => CarbonImmutable::today('Europe/Budapest')->toDateString(),
            'code' => fake()->unique()->regexify('['.Ticket::CODE_ALPHABET.']{4}'),
            'source' => TicketSource::Kiosk,
            'status' => TicketStatus::Waiting,
            'arrived_at' => now(),
            'assigned_staff_id' => null,
        ];
    }

    /**
     * Visszaigazolt foglalás jegye érkezés előtt: ->reserved()->for($appointment).
     */
    public function reserved(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => TicketSource::Appointment,
            'status' => TicketStatus::Reserved,
            'arrived_at' => null,
        ]);
    }

    /**
     * Megérkezett, behívásra váró jegy.
     */
    public function waiting(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TicketStatus::Waiting,
            'arrived_at' => now(),
        ]);
    }

    /**
     * Behívott jegy; a behívás gazdája a munkatárs. A hívás sorát (CallEvent) a teszt adja hozzá, ha kell.
     */
    public function called(Staff $staff): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TicketStatus::Called,
            'arrived_at' => now(),
            'assigned_staff_id' => $staff->id,
        ]);
    }

    /**
     * Ellátás alatt lévő jegy.
     */
    public function serving(Staff $staff): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TicketStatus::Serving,
            'arrived_at' => now(),
            'assigned_staff_id' => $staff->id,
        ]);
    }

    /**
     * Időpont nélkül érkező a sorszámkiadóról.
     */
    public function walkIn(): static
    {
        return $this->waiting()->state(fn (array $attributes) => [
            'appointment_id' => null,
            'source' => TicketSource::Kiosk,
        ]);
    }

    /**
     * Időpont nélkül érkező a telefonos QR-kódkérésből, kitalált panasszal.
     */
    public function qr(): static
    {
        return $this->waiting()->state(fn (array $attributes) => [
            'appointment_id' => null,
            'source' => TicketSource::Qr,
            'complaint' => fake()->randomElement(['Sántít a bal hátsó lábán.', 'Két napja nem eszik.', 'Gyakran vakarja a fülét.']),
            'species' => fake()->randomElement(Species::cases()),
        ]);
    }
}
