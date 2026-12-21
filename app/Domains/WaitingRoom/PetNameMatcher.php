<?php

namespace App\Domains\WaitingRoom;

use Illuminate\Support\Str;

/**
 * A QR-érkezés kisállatnév-egyeztetése (felhasználói döntés, 2026-12-15): kisbetű, ékezet és fölösleges szóköz
 * nem számít, és legfeljebb egy betű eltérés elfogadható. A jelöltet a kód választja ki, a név csak megerősít.
 */
final class PetNameMatcher
{
    public static function normalize(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Str::ascii(mb_strtolower($name))));
    }

    public static function matches(string $expected, string $given): bool
    {
        $expected = self::normalize($expected);
        $given = self::normalize($given);

        return $expected !== '' && $given !== '' && levenshtein($expected, $given) <= 1;
    }

    /**
     * A kóddal kiválasztott jegy, ha a név tűréssel egyezik. Az appointment.details legyen betöltve;
     * anonimizált (név nélküli) jelölt nem egyezik.
     */
    public static function pick(?Ticket $candidate, string $given): ?Ticket
    {
        return $candidate !== null && self::matches((string) $candidate->appointment?->details?->pet_name, $given) ? $candidate : null;
    }
}
