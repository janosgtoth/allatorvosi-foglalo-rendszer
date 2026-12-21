<?php

namespace Database\Factories\Domains\Schedule;

use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Staff\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShiftRule>
 */
class ShiftRuleFactory extends Factory
{
    protected $model = ShiftRule::class;

    /**
     * Minden hétfőn 10–20, határidő nélkül.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'staff_id' => Staff::factory(),
            'weekday' => 1,
            'parity' => WeekParity::Every,
            'start_time' => '10:00',
            'end_time' => '20:00',
            'valid_from' => null,
            'valid_until' => null,
        ];
    }

    public function odd(): static
    {
        return $this->state(fn (array $attributes) => ['parity' => WeekParity::Odd]);
    }

    public function even(): static
    {
        return $this->state(fn (array $attributes) => ['parity' => WeekParity::Even]);
    }
}
