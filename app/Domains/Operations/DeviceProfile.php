<?php

namespace App\Domains\Operations;

/**
 * A két közös tablet eszközprofilja (a TS DeviceProfile és DEVICE_PROFILE_LABELS párja). Nem emberi szerepkör.
 */
enum DeviceProfile: string
{
    case Kiosk = 'kiosk';
    case Display = 'display';

    public function label(): string
    {
        return match ($this) {
            self::Kiosk => 'Sorszámkiadó',
            self::Display => 'Behívókijelző',
        };
    }

    public function defaultName(): string
    {
        return match ($this) {
            self::Kiosk => 'Bejárati tablet',
            self::Display => 'Várótermi kijelző',
        };
    }

    /**
     * A tablet saját nézete: ide indul újraindítás után is.
     */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Kiosk => 'kiosk.show',
            self::Display => 'display.show',
        };
    }
}
