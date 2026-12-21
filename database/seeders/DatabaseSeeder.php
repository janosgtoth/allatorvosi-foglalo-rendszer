<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Jogosultsági alapadatok és az induló katalógus (csak üres katalógusba). Demóadat külön, kézzel: php artisan db:seed --class=DemoSeeder
     */
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, InitialCatalogSeeder::class]);
    }
}
