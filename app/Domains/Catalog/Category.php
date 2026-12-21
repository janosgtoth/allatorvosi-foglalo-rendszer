<?php

namespace App\Domains\Catalog;

use Database\Factories\Domains\Catalog\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Kategória vagy almenü a szolgáltatásmenüben. A szülő nem lehet saját maga vagy saját leszármazottja (KOVETELMENYEK 3.).
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property int $sort_order
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['parent_id', 'name', 'sort_order', 'active'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /** A felület `CIRCULAR_PARENT_ERROR` szövege (resources/js/pages/Admin/service-tree.ts). */
    public const CIRCULAR_PARENT_ERROR = 'A kategória nem lehet saját maga vagy saját almenüjének a szülője. Válasszon másikat!';

    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            if ($category->isDirty('parent_id') && $category->wouldCreateCycle()) {
                throw ValidationException::withMessages([
                    'parent_id' => self::CIRCULAR_PARENT_ERROR,
                ]);
            }
        });
    }

    /**
     * Igaz, ha az új szülőtől felfelé haladva visszaérünk ehhez a kategóriához.
     */
    public function wouldCreateCycle(): bool
    {
        if (! $this->exists) {
            return false;
        }

        $visited = [];
        $ancestorId = $this->parent_id;

        while ($ancestorId !== null && ! in_array($ancestorId, $visited, true)) {
            if ($ancestorId === $this->id) {
                return true;
            }

            $visited[] = $ancestorId;
            $ancestorId = static::whereKey($ancestorId)->value('parent_id');
        }

        return false;
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }
}
