<?php

namespace App\Console\Commands;

use App\Domains\Staff\StaffRole;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A bemutatópéldány (APP_ENV=demo, README „Demó Railway-en”) első telepítése: migrál, betölti a kitalált demóadatot,
 * és 1 admin + a DemoSeeder 2 orvosa véletlen jelszót kap. A jelszavakat egyszer írja ki, sehol nem tárolja.
 * Csak demó módban és csak fiók nélküli adatbázison fut.
 */
#[Signature('foglalo:demo-install')]
#[Description('Demópéldány telepítése (csak APP_ENV=demo, csak üres adatbázison): migráció, demóadat, 3 fiók véletlen jelszóval.')]
class DemoInstallCommand extends Command
{
    public const ADMIN_EMAIL = 'admin@example.test';

    /** A DemoSeeder kitalált orvosai: ezek kapnak belépési jelszót. */
    public const DOCTOR_EMAILS = ['minta.anna@example.test', 'proba.peter@example.test'];

    public function handle(): int
    {
        if (! app()->environment('demo')) {
            $this->error('A demó telepítése csak demó módban (APP_ENV=demo) futhat.');

            return self::FAILURE;
        }

        if (Schema::hasTable('users') && User::exists()) {
            $this->error('Már van fiók az adatbázisban, a telepítő nem fut le újra. A demóadat visszaállítása: php artisan foglalo:demo-reset');

            return self::FAILURE;
        }

        $this->call('migrate', ['--force' => true]);

        $accounts = DB::transaction(function (): array {
            $this->callSilently('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

            $admin = User::forceCreate([
                'name' => 'Demó Admin',
                'email' => self::ADMIN_EMAIL,
                'password' => Str::password(64),
                'email_verified_at' => now(),
            ]);
            $admin->assignRole(StaffRole::Admin);

            $users = [['Admin', $admin]];

            foreach (self::DOCTOR_EMAILS as $email) {
                $users[] = ['Orvos', User::where('email', $email)->sole()];
            }

            return array_map(function (array $entry): array {
                [$role, $user] = $entry;
                // Betűk és számok: telefonon is begépelhető.
                $password = Str::password(20, symbols: false);
                $user->forceFill(['password' => $password])->save();

                return [$role, $user->name, $user->email, $password];
            }, $users);
        });

        $this->info('Demó telepítve. A jelszavakat most írjuk ki egyetlen egyszer, mentse el őket:');
        $this->table(['Szerep', 'Név', 'E-mail', 'Jelszó'], $accounts);

        return self::SUCCESS;
    }
}
