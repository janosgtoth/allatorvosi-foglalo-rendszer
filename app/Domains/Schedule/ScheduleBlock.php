<?php

namespace App\Domains\Schedule;

use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Database\Factories\Domains\Schedule\ScheduleBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dátumos beosztási bejegyzés vagy sáv (ScheduleBlockKind). A típusonkénti alakot az adatbázis CHECK-jei őrzik:
 * a szabadság és a zárás egész napos (ends_on az utolsó nap), a többi egy napon belüli időszak.
 * A dátum naptári nap időzóna-átváltás nélkül, az idő budapesti helyi óra ("16:00:00").
 *
 * @property int $id
 * @property ScheduleBlockKind $kind
 * @property int|null $staff_id null: a teljes rendelő
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $start_time
 * @property string|null $end_time
 * @property bool $recurring hetente a starts_on napján
 * @property CarbonImmutable|null $recurring_until
 * @property int|null $target_category_id
 * @property int|null $target_service_id
 * @property CarbonImmutable|null $published_at null: tervezet (csak sávnál)
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'kind', 'staff_id', 'starts_on', 'ends_on', 'start_time', 'end_time', 'recurring', 'recurring_until',
    'target_category_id', 'target_service_id', 'published_at', 'note', 'created_by',
])]
class ScheduleBlock extends Model
{
    /** @use HasFactory<ScheduleBlockFactory> */
    use HasFactory;

    /** Időeltolással írjuk a timestamptz mezőket (lásd Appointment). */
    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function targetCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'target_category_id');
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function targetService(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'target_service_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ScheduleBlockKind::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'recurring' => 'boolean',
            'recurring_until' => 'immutable_date',
            'published_at' => 'immutable_datetime',
        ];
    }
}
