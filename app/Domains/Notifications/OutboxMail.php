<?php

namespace App\Domains\Notifications;

use App\Domains\Appointments\Appointment;
use Carbon\CarbonImmutable;
use Database\Factories\Domains\Notifications\OutboxMailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy foglalási levél a kimenőben. Címzettet nem tárol; a last_error e-mail-cím nélküli.
 *
 * @property int $id
 * @property int $appointment_id
 * @property MailKind $kind
 * @property int $appointment_revision
 * @property array{previous_starts_at?: string}|null $payload
 * @property OutboxStatus $status
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $last_attempt_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['appointment_id', 'kind', 'appointment_revision', 'payload', 'status', 'attempts', 'last_error', 'last_attempt_at', 'sent_at'])]
class OutboxMail extends Model
{
    /** @use HasFactory<OutboxMailFactory> */
    use HasFactory;

    protected $table = 'mail_outbox';

    /** Időeltolással írjuk a timestamptz mezőket (lásd Appointment). */
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MailKind::class,
            'status' => OutboxStatus::class,
            'payload' => 'array',
            'last_attempt_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
