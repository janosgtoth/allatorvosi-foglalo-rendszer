<?php

namespace App\Console\Commands;

use App\Domains\Staff\StaffRole;
use App\Models\User;
use Database\Seeders\InitialCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Az első (vagy további) admin fiók létrehozása. Alapjelszó nincs: a jelszót rejtett bevitellel kéri,
 * nem interaktív futásnál kizárólag a FOGLALO_ADMIN_PASSWORD környezeti változóból veszi, parancssori argumentumból soha.
 */
#[Signature('foglalo:admin
    {--name= : A teljes név}
    {--email= : Az e-mail-cím (ezzel lép be)}
    {--bookable : Foglalható munkatársi profilt is készít}
    {--display-name= : Megjelenített név a naptárban (alapból a név)}')]
#[Description('Admin fiók létrehozása. Nem interaktív futásnál a jelszó a FOGLALO_ADMIN_PASSWORD környezeti változóból jön.')]
class CreateAdminCommand extends Command
{
    public const PASSWORD_ENV = 'FOGLALO_ADMIN_PASSWORD';

    public function handle(): int
    {
        $interactive = $this->input->isInteractive();

        $name = $this->option('name') ?? ($interactive ? $this->ask('Név') : null);
        $email = $this->option('email') ?? ($interactive ? $this->ask('E-mail-cím') : null);
        $password = getenv(self::PASSWORD_ENV) ?: null;
        $passwordConfirmation = $password;

        if ($password === null && $interactive) {
            $password = $this->secret('Jelszó (legalább 12 karakter)');
            $passwordConfirmation = $this->secret('Jelszó még egyszer');
        }

        $bookable = $this->option('bookable')
            || ($interactive && $this->confirm('Foglalható munkatársi profilt is készít?', false));
        $displayName = $this->option('display-name')
            ?? ($bookable && $interactive ? $this->ask('Megjelenített név a naptárban', $name) : $name);

        $validator = Validator::make([
            'name' => $name,
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
            'display_name' => $displayName,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'string', 'min:12', Password::default(), 'confirmed'],
            'display_name' => [Rule::requiredIf($bookable), 'nullable', 'string', 'max:255'],
        ], [
            'password.required' => 'Adjon meg jelszót! Nem interaktív futásnál a '.self::PASSWORD_ENV.' környezeti változóban.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();

        DB::transaction(function () use ($data, $bookable): void {
            (new RolesAndPermissionsSeeder)->run();
            (new InitialCatalogSeeder)->run();

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole(StaffRole::Admin);

            if ($bookable) {
                $user->staff()->create(['display_name' => $data['display_name']]);
            }
        });

        $this->info("Admin fiók létrehozva: {$data['email']}");

        return self::SUCCESS;
    }
}
