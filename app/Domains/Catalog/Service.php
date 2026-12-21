<?php

namespace App\Domains\Catalog;

use App\Domains\Staff\Staff;
use Database\Factories\Domains\Catalog\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Foglalható szolgáltatás. A jogosult munkatársak pozitív engedélyező listája a service_staff tábla.
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property int $duration_min
 * @property ServiceVisibility $visibility
 * @property ApprovalMode $approval_mode
 * @property string|null $description
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['category_id', 'name', 'duration_min', 'visibility', 'approval_mode', 'description', 'sort_order', 'archived_at'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsToMany<Staff, $this>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => ServiceVisibility::class,
            'approval_mode' => ApprovalMode::class,
            'archived_at' => 'datetime',
        ];
    }
}
