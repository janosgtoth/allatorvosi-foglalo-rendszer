<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Az E2E-próba (Playwright) előkészítése: a foglalo_test adatbázist újraépíti, betölti a forgatókönyvet
 * (Database\Seeders\E2e\<Név>Scenario), és a belépési adatokat, párosítókódokat, linkeket JSON-ban írja ki.
 * Más adatbázison semmit nem ír. A Pest-tel közös tesztzárat a hívó tartja (README, „E2E-próba”).
 */
#[Signature('foglalo:e2e-prepare {scenario : A forgatókönyv neve, pl. WaitingRoom}')]
#[Description('E2E-próbaadatok a foglalo_test adatbázison (migrate:fresh + forgatókönyv), JSON-kimenettel.')]
class E2ePrepareCommand extends Command
{
    public const DATABASE = 'foglalo_test';

    public function handle(): int
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== self::DATABASE) {
            $this->error('Az E2E-előkészítés csak a(z) '.self::DATABASE." adatbázison futhat, nem ezen: {$database}.");

            return self::FAILURE;
        }

        $scenario = 'Database\\Seeders\\E2e\\'.Str::studly((string) $this->argument('scenario')).'Scenario';

        if (! is_subclass_of($scenario, Seeder::class)) {
            $this->error("Nincs ilyen E2E-forgatókönyv: {$scenario}.");

            return self::FAILURE;
        }

        $this->callSilently('migrate:fresh', ['--force' => true]);

        $this->line((string) json_encode(app($scenario)->run(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
