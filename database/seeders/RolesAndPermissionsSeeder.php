<?php

namespace Database\Seeders;

use App\Domains\Staff\Capability;
use App\Domains\Staff\StaffRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Szerepkörök és jogok. Személyes adatot nem tölt, ezért élesben is futtatható; többször futtatva sem duplikál.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Capability::cases() as $capability) {
            Permission::findOrCreate($capability->value);
        }

        foreach (StaffRole::cases() as $role) {
            Role::findOrCreate($role->value)->syncPermissions($role->capabilities());
        }
    }
}
