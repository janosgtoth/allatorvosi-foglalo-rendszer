<?php

namespace App\Domains\Appointments;

/**
 * Az e-mailes érkezési és lemondási link. Saját HMAC, nem URL::signedRoute: a hoszttól független (belső és nyilvános bejárat),
 * útvonal nélkül is előállítható. Lejárat nincs benne: az időablak és az állapot dönt, a visszavonást a credential_version adja.
 * A két link aláírása célonként különbözik, így az érkezési linkből nem lesz lemondás, és fordítva.
 */
final class ArrivalLink
{
    /** Mindig az APP_URL (nyilvános cím): a levél a belső bejárat kérésén belül is készülhet (sync queue). */
    public static function url(Appointment $appointment): string
    {
        return self::build($appointment, 'erkezes', 'arrival');
    }

    /** A lemondási (függő kérelemnél visszavonási) link (demó-visszajelzés 05). */
    public static function cancelUrl(Appointment $appointment): string
    {
        return self::build($appointment, 'lemondas', 'cancel');
    }

    public static function isValid(Appointment $appointment, mixed $version, mixed $signature): bool
    {
        return self::signedVersion($appointment, $version, $signature, 'arrival') === $appointment->credential_version;
    }

    /** A linkben aláírt credential_version, ha az aláírás erre a vizitre és célra stimmel; különben null. */
    public static function signedVersion(Appointment $appointment, mixed $version, mixed $signature, string $purpose): ?int
    {
        return is_scalar($version) && is_scalar($signature)
            && hash_equals(self::signature($purpose, $appointment->public_id, (int) $version), (string) $signature)
            ? (int) $version
            : null;
    }

    private static function build(Appointment $appointment, string $path, string $purpose): string
    {
        return rtrim((string) config('app.url'), '/')."/{$path}/".$appointment->public_id.'?v='.$appointment->credential_version
            .'&s='.self::signature($purpose, $appointment->public_id, $appointment->credential_version);
    }

    private static function signature(string $purpose, string $publicId, int $version): string
    {
        return hash_hmac('sha256', "{$purpose}|{$publicId}|{$version}", (string) config('app.key'));
    }
}
