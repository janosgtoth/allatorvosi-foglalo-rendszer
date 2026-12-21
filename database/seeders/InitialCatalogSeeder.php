<?php

namespace Database\Seeders;

use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\ServiceVisibility;
use Illuminate\Database\Seeder;

/**
 * Induló katalógus (KOVETELMENYEK 3. induló mintái és a rövid ügyintézés), élesben is fut.
 * Csak üres katalógusba tölt, így nem duplikál, és nem hozza vissza az admin által átnevezett vagy archivált elemet.
 * Minden szolgáltatás nyilvános, kézi jóváhagyású, jogosult munkatárs nélkül: amíg az admin nem rendel hozzá senkit, nem foglalható.
 */
class InitialCatalogSeeder extends Seeder
{
    /**
     * @var array<string, array<string, int>> kategória => [szolgáltatás => perc]
     */
    public const CATALOG = [
        'Rövid beavatkozások' => ['Oltás' => 10, 'Karomvágás' => 10],
        'Vizsgálatok' => ['Betegvizsgálat' => 20],
        'Hosszabb beavatkozások' => ['Hosszabb beavatkozás' => 30],
        'Rövid ügyintézés' => ['Gyógyszervásárlás' => 5, 'Székletminta leadása' => 5],
    ];

    public function run(): void
    {
        if (Category::exists()) {
            return;
        }

        $categoryOrder = 0;

        foreach (self::CATALOG as $categoryName => $services) {
            $category = Category::create(['name' => $categoryName, 'sort_order' => ++$categoryOrder, 'active' => true]);
            $serviceOrder = 0;

            foreach ($services as $serviceName => $minutes) {
                $category->services()->create([
                    'name' => $serviceName,
                    'duration_min' => $minutes,
                    'visibility' => ServiceVisibility::Public,
                    'approval_mode' => ApprovalMode::Manual,
                    'sort_order' => ++$serviceOrder,
                ]);
            }
        }
    }
}
