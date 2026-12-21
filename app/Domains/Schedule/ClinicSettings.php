<?php

namespace App\Domains\Schedule;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A rendelő egysoros beállításai (id = 1). Sor hiányában az alapértékek élnek: ISO-hétparitás.
 *
 * @property int $id
 * @property WeekParityMode $week_parity_mode
 * @property CarbonImmutable|null $week_parity_anchor hétfő; az ottani hét páratlan (K9)
 * @property bool $kiosk_issuing_paused a sorszámkiadó kézi szüneteltetése (ATVETEL 05/07)
 * @property string|null $kiosk_paused_message a szünetben mutatott tájékoztató; null: az alapszöveg
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['week_parity_mode', 'week_parity_anchor', 'kiosk_issuing_paused', 'kiosk_paused_message'])]
class ClinicSettings extends Model
{
    protected $table = 'clinic_settings';

    /** @var array<string, mixed> */
    protected $attributes = [
        'id' => 1,
        'week_parity_mode' => 'iso',
        'kiosk_issuing_paused' => false,
    ];

    public static function current(): self
    {
        return self::find(1) ?? new self;
    }

    protected static function booted(): void
    {
        static::saving(function (ClinicSettings $settings): void {
            if ($settings->week_parity_anchor !== null && ! $settings->week_parity_anchor->isMonday()) {
                throw ValidationException::withMessages([
                    'week_parity_anchor' => 'A hétváltás kezdőnapja csak hétfő lehet.',
                ]);
            }

            if ($settings->week_parity_mode === WeekParityMode::Anchored && $settings->week_parity_anchor === null) {
                throw ValidationException::withMessages([
                    'week_parity_anchor' => 'A rögzített hétváltáshoz meg kell adni a kezdő hétfőt.',
                ]);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'week_parity_mode' => WeekParityMode::class,
            'week_parity_anchor' => 'immutable_date',
            'kiosk_issuing_paused' => 'boolean',
        ];
    }
}
