<?php

namespace App\Domains\Appointments;

use Database\Factories\Domains\Appointments\BookingDetailsFactory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * A gazdi által megadott adatok. Név, kisállatnév és e-mail az anonimizáláskor törlődik; a faj és a panasz marad.
 *
 * @property int $id
 * @property int $appointment_id
 * @property string|null $owner_name
 * @property string|null $pet_name
 * @property bool|null $returning null: kézi foglalásnál nem adták meg
 * @property Species|null $species
 * @property string|null $email
 * @property string|null $optional_note
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['appointment_id', 'owner_name', 'pet_name', 'returning', 'species', 'email', 'optional_note'])]
#[Hidden(['owner_name', 'pet_name', 'email', 'optional_note'])]
class BookingDetails extends Model
{
    /** @use HasFactory<BookingDetailsFactory> */
    use HasFactory;

    protected $table = 'booking_details';

    /**
     * Az adatlap szabályai a foglaló kérésekhez (KOVETELMENYEK 4.3): új állatnál a faj kötelező.
     * Online foglalásnál az e-mail és a „Járt már nálunk?” kötelező, kézi (személyzeti) foglalásnál egyik sem (felhasználói döntés).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, array<int, ValidationRule|string|mixed>>
     */
    public static function rules(array $input, bool $online = true): array
    {
        // Megválaszolatlan kérdésnél a faj nem kötelező: a filter_var a null-t és az üres szöveget false-nak venné.
        $returning = $input['returning'] ?? null;
        $isNewPet = $returning !== null && $returning !== ''
            && filter_var($returning, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === false;

        return [
            'owner_name' => ['required', 'string', 'max:255'],
            'pet_name' => ['required', 'string', 'max:255'],
            'returning' => [$online ? 'required' : 'nullable', 'boolean'],
            'species' => [Rule::requiredIf($isNewPet), 'nullable', Rule::enum(Species::class)],
            'email' => [$online ? 'required' : 'nullable', 'string', 'email', 'max:255'],
            'optional_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'returning' => 'boolean',
            'species' => Species::class,
            'anonymized_at' => 'datetime',
        ];
    }
}
