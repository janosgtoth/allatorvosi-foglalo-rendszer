<?php

namespace Tests;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public const TEST_DATABASE = 'foglalo_test';

    /**
     * A RefreshDatabase a migrate:fresh után egyszer betölti a szerepköröket és jogokat (élesben is futó seeder).
     */
    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    /**
     * Adatot törlő tesztfuttatás csak a külön teszt-adatbázison történhet.
     * A setUpTraits fut a RefreshDatabase előtt, és – a trait-hookkal szemben – a tesztosztály nem írja felül.
     */
    protected function setUpTraits()
    {
        $this->ensureTestDatabase();

        return parent::setUpTraits();
    }

    protected function ensureTestDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== self::TEST_DATABASE) {
            throw new RuntimeException('A tesztek csak a(z) '.self::TEST_DATABASE." adatbázison futhatnak, nem ezen: {$database}.");
        }
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
