<?php

namespace App\Domains\Appointments;

use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use Carbon\CarbonImmutable;
use Database\Factories\Domains\Appointments\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Egy vizit egy munkatársnál. A szolgáltatás neve és hossza pillanatkép; az átfedést a no_staff_overlap kényszer zárja ki.
 *
 * @property int $id
 * @property string $public_id
 * @property int $staff_id
 * @property int $service_id
 * @property string $service_name
 * @property int $duration_min
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property AppointmentStatus $status
 * @property AppointmentSource $source
 * @property int $credential_version
 * @property int $revision
 * @property int|null $created_by
 * @property string|null $request_key
 * @property string|null $request_fingerprint
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['staff_id', 'service_id', 'service_name', 'duration_min', 'starts_at', 'ends_at', 'status', 'source', 'created_by', 'request_key', 'request_fingerprint'])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /** Időeltolással írjuk a timestamptz mezőket, így a budapesti idővel megadott kezdés sem csúszik el. */
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected static function booted(): void
    {
        // Véletlen (v4) azonosító az érkezési linkhez; nem sorrendi, nem kitalálható.
        static::creating(fn (Appointment $appointment) => $appointment->public_id ??= (string) Str::uuid());
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return HasOne<BookingDetails, $this>
     */
    public function details(): HasOne
    {
        return $this->hasOne(BookingDetails::class);
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'status' => AppointmentStatus::class,
            'source' => AppointmentSource::class,
        ];
    }
}
