<?php

namespace App\Domains\Schedule;

use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Database\Factories\Domains\Schedule\ShiftRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Egy munkatárs heti műszakja egy napon, minden, páratlan vagy páros héten. Az idő budapesti helyi óra,
 * az érvényesség naptári nap (null: nyitott); a dátum időzóna-átváltás nélkül, a Y-m-d értéke számít.
 *
 * @property int $id
 * @property int $staff_id
 * @property int $weekday 1 = hétfő … 7 = vasárnap
 * @property WeekParity $parity
 * @property string $start_time
 * @property string $end_time
 * @property CarbonImmutable|null $valid_from
 * @property CarbonImmutable|null $valid_until
 * @property int|null $room_id a műszak rendelője (heti váltás a páros/páratlan hetes szabállyal)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['staff_id', 'weekday', 'parity', 'start_time', 'end_time', 'valid_from', 'valid_until', 'room_id'])]
class ShiftRule extends Model
{
    /** @use HasFactory<ShiftRuleFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** A szabály érvényes-e a helyi napon: a hét napja, a hét paritása és az érvényesség (dátumként) szerint. */
    public function appliesOn(CarbonImmutable $localDay, WeekParity $parity): bool
    {
        $date = $localDay->toDateString();

        return $this->weekday === $localDay->dayOfWeekIso
            && ($this->parity === WeekParity::Every || $this->parity === $parity)
            && ($this->valid_from === null || $this->valid_from->toDateString() <= $date)
            && ($this->valid_until === null || $date <= $this->valid_until->toDateString());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'parity' => WeekParity::class,
            'valid_from' => 'immutable_date',
            'valid_until' => 'immutable_date',
        ];
    }
}
