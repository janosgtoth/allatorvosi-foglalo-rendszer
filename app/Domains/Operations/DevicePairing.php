<?php

namespace App\Domains\Operations;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Párosítás: az admin egyszer használható, rövid ideig érvényes kódot kér egy profilhoz, a tablet
 * a saját képernyőjén beváltja, és cserébe eszköztokent kap. Kódot és tokent csak lenyomatként tárolunk,
 * a naplóba csak azonosítók kerülnek.
 */
class DevicePairing
{
    /** Jól megkülönböztethető karakterek (a felület demókódjával egyező ábécé). */
    public const CODE_ALPHABET = 'ACDEFHJKMNPRTUVWXY34679';

    public const CODE_TTL_MINUTES = 10;

    /**
     * Új kód a profilhoz; a még párosításra váró eszköz kódját lecseréli.
     *
     * @return array{device: Device, code: string}
     */
    public function start(DeviceProfile $profile, User $admin): array
    {
        $code = collect(range(1, 8))->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])->implode('');

        $device = DB::transaction(function () use ($profile, $admin, $code): Device {
            $device = Device::where('profile', $profile)->whereNull('revoked_at')->lockForUpdate()->first()
                ?? new Device(['profile' => $profile, 'name' => $profile->defaultName(), 'created_by' => $admin->id]);

            if ($device->paired_at !== null) {
                throw ValidationException::withMessages([
                    'profile' => "Már van párosított {$profile->label()}. Új párosítás előtt vonja vissza a hozzáférését.",
                ]);
            }

            $device->fill([
                'pairing_code_hash' => self::hash($code),
                'pairing_expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
            ])->save();

            return $device;
        });

        Log::info('device.pairing_started', ['device_id' => $device->id, 'profile' => $profile->value, 'user_id' => $admin->id]);

        return ['device' => $device, 'code' => substr($code, 0, 4).'-'.substr($code, 4)];
    }

    /**
     * A kód beváltása a profilhoz. Hibás, lejárt, már felhasznált vagy másik profilhoz szóló kódra null.
     *
     * @return array{device: Device, token: string}|null
     */
    public function redeem(DeviceProfile $profile, string $code, ?string $ip): ?array
    {
        $token = Str::random(64);

        $device = DB::transaction(function () use ($profile, $code, $token): ?Device {
            $device = Device::where('profile', $profile)
                ->where('pairing_code_hash', self::hash($code))
                ->where('pairing_expires_at', '>', now())
                ->whereNull('paired_at')
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->first();

            $device?->forceFill([
                'pairing_code_hash' => null,
                'pairing_expires_at' => null,
                'token_hash' => hash('sha256', $token),
                'paired_at' => now(),
                'last_seen_at' => now(),
            ])->save();

            return $device;
        });

        if ($device === null) {
            Log::warning('device.pairing_rejected', ['profile' => $profile->value, 'ip' => $ip]);

            return null;
        }

        Log::info('device.paired', ['device_id' => $device->id, 'profile' => $profile->value, 'ip' => $ip]);

        return ['device' => $device, 'token' => $token];
    }

    public function revoke(Device $device, User $admin): void
    {
        $device->forceFill(['revoked_at' => now(), 'pairing_code_hash' => null, 'pairing_expires_at' => null])->save();

        Log::info('device.revoked', ['device_id' => $device->id, 'profile' => $device->profile->value, 'user_id' => $admin->id]);
    }

    /**
     * A kód lenyomata: nagybetűsen, kötőjel és szóköz nélkül.
     */
    private static function hash(string $code): string
    {
        return hash('sha256', preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) ?? '');
    }
}
