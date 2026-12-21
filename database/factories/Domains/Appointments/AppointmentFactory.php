<?php

namespace Database\Factories\Domains\Appointments;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentSource;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    /**
     * Visszaigazolt online foglalás holnap 16:00-tól (budapesti idő); a vég a pillanatkép hosszából adódik.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'staff_id' => Staff::factory(),
            'service_id' => Service::factory(),
            'service_name' => fn (array $attributes) => Service::whereKey($attributes['service_id'])->value('name'),
            'duration_min' => fn (array $attributes) => Service::whereKey($attributes['service_id'])->value('duration_min'),
            'starts_at' => CarbonImmutable::tomorrow('Europe/Budapest')->setTime(16, 0),
            'ends_at' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_at'])->addMinutes($attributes['duration_min']),
            'status' => AppointmentStatus::Confirmed,
            'source' => AppointmentSource::Online,
            'created_by' => null,
        ];
    }

    /**
     * Kezdés budapesti helyi időben, pl. at('2027-01-13 16:00').
     */
    public function at(string $localStart): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => CarbonImmutable::parse($localStart, 'Europe/Budapest'),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AppointmentStatus::Pending,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AppointmentStatus::Cancelled,
        ]);
    }

    public function byStaff(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => AppointmentSource::Staff,
        ]);
    }
}
