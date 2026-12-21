<?php

namespace Database\Factories\Domains\Schedule;

use App\Domains\Schedule\OpeningHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OpeningHour>
 */
class OpeningHourFactory extends Factory
{
    protected $model = OpeningHour::class;

    /**
     * Hétfő 10–20. Napot váltani: ->create(['weekday' => 6]); naponta legfeljebb egy sor lehet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'weekday' => 1,
            'start_time' => '10:00',
            'end_time' => '20:00',
        ];
    }
}
