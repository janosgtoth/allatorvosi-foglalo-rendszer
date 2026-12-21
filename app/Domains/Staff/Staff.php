<?php

namespace App\Domains\Staff;

use App\Domains\Schedule\Room;
use App\Models\User;
use Database\Factories\Domains\Staff\StaffFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Foglalható munkatársi profil. A fiók (users) és a profil külön adat: az admin jog nem tesz valakit foglalható orvossá.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $display_name
 * @property bool $active
 * @property bool $online_visible
 * @property int|null $default_room_id a behívás alapértelmezett célállomása, ha a beosztás nem ad rendelőt
 * @property int|null $default_service_id a kézi foglalás alapértelmezett vizittípusa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'display_name', 'active', 'online_visible', 'default_room_id', 'default_service_id'])]
class Staff extends Model
{
    /** @use HasFactory<StaffFactory> */
    use HasFactory;

    protected $table = 'staff';

    /**
     * @return BelongsTo<Room, $this>
     */
    public function defaultRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'default_room_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'online_visible' => 'boolean',
        ];
    }
}
