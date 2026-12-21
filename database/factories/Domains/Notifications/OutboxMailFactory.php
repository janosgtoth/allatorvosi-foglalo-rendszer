<?php

namespace Database\Factories\Domains\Notifications;

use App\Domains\Appointments\Appointment;
use App\Domains\Notifications\MailKind;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Notifications\OutboxStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutboxMail>
 */
class OutboxMailFactory extends Factory
{
    protected $model = OutboxMail::class;

    /**
     * Küldésre váró visszaigazolás a vizit aktuális revíziójával.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            'kind' => MailKind::Confirmation,
            'appointment_revision' => fn (array $attributes) => Appointment::whereKey($attributes['appointment_id'])->value('revision'),
            'status' => OutboxStatus::Pending,
        ];
    }

    /**
     * Végleg sikertelen levél, e-mail-cím nélküli hibaszöveggel.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OutboxStatus::Failed,
            'attempts' => 8,
            'last_error' => 'Connection could not be established with host "mailpit:1025".',
            'last_attempt_at' => now(),
        ]);
    }
}
