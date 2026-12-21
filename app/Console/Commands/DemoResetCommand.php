<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * A bemutatópéldány éjszakai visszaállítása (routes/console.php, 03:00): a fiókok a jelszavakkal, a munkatársi
 * profilok és a párosított eszközök maradnak; a foglalások, a jegyek, a levelek, a beosztás és a szolgáltatáslista
 * a mai naphoz igazított demó-alapállapotra áll (DemoSeeder). Ha a MAILPIT_API_URL meg van adva, a Mailpit is kiürül.
 * Csak demó módban fut.
 */
#[Signature('foglalo:demo-reset')]
#[Description('Demóadat visszaállítása (csak APP_ENV=demo): a fiókok és az eszközök maradnak, minden más alapállapotra.')]
class DemoResetCommand extends Command
{
    /**
     * Minden tábla, amelyet a demó használata ír, a fiókok, a munkatársak és az eszközök kivételével.
     * CASCADE nélkül: ha egy új tábla hivatkozik ezekre, a TRUNCATE hibát ad, és semmi nem törlődik.
     */
    public const RESET_TABLES = [
        'call_events', 'mail_outbox', 'tickets', 'booking_details', 'appointments',
        'schedule_blocks', 'shift_rules', 'opening_hours', 'clinic_settings',
        'service_staff', 'services', 'categories', 'jobs', 'failed_jobs',
    ];

    public function handle(): int
    {
        if (! app()->environment('demo')) {
            $this->error('A demó visszaállítása csak demó módban (APP_ENV=demo) futhat.');

            return self::FAILURE;
        }

        DB::transaction(function (): void {
            DB::statement('TRUNCATE '.implode(', ', self::RESET_TABLES).' RESTART IDENTITY');
            // Az újraszámozott szolgáltatások között a régi azonosító másik vizittípusra mutatna.
            DB::table('staff')->update(['default_service_id' => null]);
            // A rendelőlista is a kiinduló állapotra áll: törléskor az orvosok rendelője üres lesz, a seeder újra kiosztja.
            DB::table('rooms')->delete();
            $this->callSilently('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        });

        $this->info('A demóadat visszaállt. A fiókok és az eszközök megmaradtak.');
        $this->clearMailpit();

        return self::SUCCESS;
    }

    private function clearMailpit(): void
    {
        $apiUrl = config('services.mailpit.api_url');

        if (! $apiUrl) {
            return;
        }

        try {
            $cleared = Http::timeout(10)->delete(rtrim($apiUrl, '/').'/api/v1/messages')->successful();
        } catch (ConnectionException) {
            $cleared = false;
        }

        $cleared
            ? $this->info('A Mailpit kiürült.')
            : $this->warn('A Mailpitet nem sikerült kiüríteni; az adatbázis visszaállt.');
    }
}
