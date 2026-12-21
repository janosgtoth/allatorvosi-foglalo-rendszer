<?php

namespace Database\Factories\Domains\Staff;

use App\Domains\Staff\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Staff>
 */
class StaffFactory extends Factory
{
    /** A modul-névtér (App\Domains) miatt a modellt nem tudja kitalálni a gyár nevéből. */
    protected $model = Staff::class;

    /**
     * Fiók nélküli, aktív, online is látható profil. Fiókhoz: ->for(User::factory()->staff()).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'display_name' => 'dr. '.fake()->name(),
            'active' => true,
            'online_visible' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
        ]);
    }
}
