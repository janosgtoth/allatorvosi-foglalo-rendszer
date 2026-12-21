<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Database\Factories\Domains\WaitingRoom\CallEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Egy behívás vagy ismétlés. A sorszám (sequence) a szerveroldali, egységes sorrend a kijelzőn.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $sequence
 * @property CallKind $kind
 * @property int $staff_id
 * @property string|null $destination
 * @property CarbonImmutable $called_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['ticket_id', 'sequence', 'kind', 'staff_id', 'destination', 'called_at'])]
class CallEvent extends Model
{
    /** @use HasFactory<CallEventFactory> */
    use HasFactory;

    /** Időeltolással írjuk a timestamptz mezőket (lásd Ticket). */
    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CallKind::class,
            'called_at' => 'immutable_datetime',
        ];
    }
}
