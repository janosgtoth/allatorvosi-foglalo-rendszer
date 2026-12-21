<?php

namespace Database\Factories\Domains\Appointments;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\Species;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingDetails>
 */
class BookingDetailsFactory extends Factory
{
    protected $model = BookingDetails::class;

    /**
     * Új állat (faj megadva), kitalált névvel és @example.test címmel.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            'owner_name' => fake()->name(),
            'pet_name' => fake()->randomElement(['Bodri', 'Cirmi', 'Mogyoró', 'Füles', 'Pamacs']),
            'returning' => false,
            'species' => Species::Dog,
            'email' => fake()->unique()->userName().'@example.test',
            'optional_note' => null,
        ];
    }

    /**
     * Visszatérő gazdi: a faj nem kötelező.
     */
    public function returning(): static
    {
        return $this->state(fn (array $attributes) => [
            'returning' => true,
            'species' => null,
        ]);
    }
}
