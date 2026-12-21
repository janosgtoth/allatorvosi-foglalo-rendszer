<?php

namespace Database\Factories\Domains\Operations;

use App\Domains\Operations\Device;
use App\Domains\Operations\DeviceProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    protected $model = Device::class;

    /**
     * Párosított sorszámkiadó. A nyílt token a sütibe kerül: ->paired('token'), majd withCookie(Device::COOKIE, 'token').
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Bejárati tablet',
            'profile' => DeviceProfile::Kiosk,
            'token_hash' => hash('sha256', fake()->unique()->sha1()),
            'paired_at' => now(),
            'last_seen_at' => now(),
        ];
    }

    public function display(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Várótermi kijelző',
            'profile' => DeviceProfile::Display,
        ]);
    }

    public function paired(string $token): static
    {
        return $this->state(fn (array $attributes) => [
            'token_hash' => hash('sha256', $token),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'revoked_at' => now(),
        ]);
    }
}
