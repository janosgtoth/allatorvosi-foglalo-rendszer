<?php

namespace Database\Factories\Domains\Schedule;

use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Staff\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleBlock>
 */
class ScheduleBlockFactory extends Factory
{
    protected $model = ScheduleBlock::class;

    /**
     * Egy munkatárs közzétett szünete egy jövőbeli napon, 12:00–12:30. A napot a starts_on adja;
     * az ends_on alapból ugyanaz (több napos szabadsághoz, záráshoz add meg külön).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => ScheduleBlockKind::Break,
            'staff_id' => Staff::factory(),
            'starts_on' => fake()->dateTimeBetween('+1 day', '+30 days')->format('Y-m-d'),
            'ends_on' => fn (array $attributes) => $attributes['starts_on'],
            'start_time' => '12:00',
            'end_time' => '12:30',
            'recurring' => false,
            'recurring_until' => null,
            'target_category_id' => null,
            'target_service_id' => null,
            'published_at' => now(),
            'note' => null,
            'created_by' => null,
        ];
    }

    public function break(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => ScheduleBlockKind::Break]);
    }

    /** Egész napos; az utolsó nap az ends_on. */
    public function leave(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ScheduleBlockKind::Leave,
            'start_time' => null,
            'end_time' => null,
        ]);
    }

    /** A teljes rendelő zárva, egész napos; az utolsó nap az ends_on. */
    public function closure(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ScheduleBlockKind::Closure,
            'staff_id' => null,
            'start_time' => null,
            'end_time' => null,
        ]);
    }

    public function onlineWindow(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ScheduleBlockKind::OnlineWindow,
            'start_time' => '16:00',
            'end_time' => '20:00',
        ]);
    }

    /** A cél egy kategória (a leszármazottaival) vagy egy szolgáltatás. */
    public function internalWindow(Category|Service $target): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ScheduleBlockKind::InternalWindow,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'target_category_id' => $target instanceof Category ? $target->id : null,
            'target_service_id' => $target instanceof Service ? $target->id : null,
        ]);
    }

    public function shiftOverride(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ScheduleBlockKind::ShiftOverride,
            'start_time' => '08:00',
            'end_time' => '14:00',
        ]);
    }

    public function openingOverride(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ScheduleBlockKind::OpeningOverride,
            'staff_id' => null,
            'start_time' => '08:00',
            'end_time' => '14:00',
        ]);
    }

    /** Közzététel nélküli tervezet; csak sávnál megengedett (K6). */
    public function draft(): static
    {
        return $this->state(fn (array $attributes) => ['published_at' => null]);
    }

    /** Hetente a starts_on napján, vég nélkül. */
    public function recurring(): static
    {
        return $this->state(fn (array $attributes) => ['recurring' => true]);
    }
}
