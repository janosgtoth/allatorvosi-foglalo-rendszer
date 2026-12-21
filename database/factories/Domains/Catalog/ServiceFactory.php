<?php

namespace Database\Factories\Domains\Catalog;

use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceVisibility;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    /**
     * Nyilvános, automatikusan visszaigazolt, 20 perces szolgáltatás.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => fake()->unique()->words(2, true),
            'duration_min' => 20,
            'visibility' => ServiceVisibility::Public,
            'approval_mode' => ApprovalMode::Auto,
            'description' => null,
            'sort_order' => 0,
            'archived_at' => null,
        ];
    }

    public function internal(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => ServiceVisibility::Internal,
        ]);
    }

    public function manualApproval(): static
    {
        return $this->state(fn (array $attributes) => [
            'approval_mode' => ApprovalMode::Manual,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'archived_at' => now(),
        ]);
    }
}
