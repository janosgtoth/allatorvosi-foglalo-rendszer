<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\Species;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Database\Factories\Domains\WaitingRoom\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Behívójegy név nélkül: négykarakteres kód, egyedi a helyi rendelési napon (mindkét csatornán).
 * A QR-jegy panasza és faja csak a személyzeti várólistán látszik, ezért a panasz rejtett.
 *
 * @property int $id
 * @property int|null $appointment_id
 * @property CarbonImmutable $service_date
 * @property string $code
 * @property TicketSource $source
 * @property TicketStatus $status
 * @property CarbonImmutable|null $arrived_at
 * @property int|null $assigned_staff_id
 * @property int $revision
 * @property string|null $request_key
 * @property string|null $complaint
 * @property Species|null $species
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['appointment_id', 'service_date', 'code', 'source', 'status', 'arrived_at', 'assigned_staff_id', 'request_key', 'complaint', 'species', 'void_reason'])]
#[Hidden(['complaint'])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    /** Jól megkülönböztethető karakterek (a TS CALL_CODE_ALPHABET párja): kimarad a B, G, I, L, O, Q, S, Z, 0 és 1. */
    public const CODE_ALPHABET = 'ACDEFHJKMNPRTUVWXY23456789';

    /** Időeltolással írjuk a timestamptz mezőket (lásd Appointment). */
    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_staff_id');
    }

    /**
     * @return HasMany<CallEvent, $this>
     */
    public function callEvents(): HasMany
    {
        return $this->hasMany(CallEvent::class);
    }

    /**
     * @return HasOne<CallEvent, $this>
     */
    public function latestCall(): HasOne
    {
        return $this->hasOne(CallEvent::class)->latestOfMany('sequence');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_date' => 'immutable_date',
            'source' => TicketSource::class,
            'status' => TicketStatus::class,
            'arrived_at' => 'immutable_datetime',
            'species' => Species::class,
        ];
    }
}
