<?php

namespace App\Domains\Operations;

use Carbon\CarbonImmutable;
use Database\Factories\Domains\Operations\DeviceFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Jóváhagyott közös tablet. Állapota: párosításra vár (van érvényes kódja), párosítva (van tokenje) vagy visszavonva.
 *
 * @property int $id
 * @property string $name
 * @property DeviceProfile $profile
 * @property string|null $pairing_code_hash
 * @property CarbonImmutable|null $pairing_expires_at
 * @property string|null $token_hash
 * @property CarbonImmutable|null $paired_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $last_seen_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'profile', 'pairing_code_hash', 'pairing_expires_at', 'created_by'])]
#[Hidden(['pairing_code_hash', 'token_hash'])]
class Device extends Model implements AuthenticatableContract
{
    // A `device` guard felhasználója (privát csatornák a tableten, munkamenet nélkül).
    use Authenticatable;

    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    /** A tablet hosszú életű, httpOnly sütije: benne az eszköztoken (a Laravel titkosítja). */
    public const COOKIE = 'foglalo_device';

    /** Időeltolással írjuk a timestamptz mezőket (lásd Appointment). */
    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * A kérés sütijéhez tartozó, párosított és vissza nem vont eszköz. Közben frissíti az utolsó kapcsolatot.
     */
    public static function fromRequest(Request $request): ?self
    {
        $token = $request->cookie(self::COOKIE);

        if (! is_string($token) || $token === '') {
            return null;
        }

        $device = self::where('token_hash', hash('sha256', $token))
            ->whereNotNull('paired_at')
            ->whereNull('revoked_at')
            ->first();

        // Félpercenként elég írni: a felület két perc csend után jelez.
        if ($device && ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subSeconds(30)))) {
            $device->forceFill(['last_seen_at' => now()])->save();
        }

        return $device;
    }

    /**
     * @return 'pairing'|'paired'|'revoked'
     */
    public function status(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->paired_at !== null => 'paired',
            default => 'pairing',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'profile' => DeviceProfile::class,
            'pairing_expires_at' => 'immutable_datetime',
            'paired_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }
}
