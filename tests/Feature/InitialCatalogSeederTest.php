<?php

use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceVisibility;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('üres adatbázison betölti a négy kategóriát és a hat szolgáltatást, munkatárs nélkül', function () {
    $this->seed(DatabaseSeeder::class);

    $catalog = Service::with('category')->get()
        ->mapWithKeys(fn (Service $service) => ["{$service->category->name} › {$service->name}" => $service->duration_min])
        ->all();

    expect(Category::pluck('name')->all())
        ->toEqualCanonicalizing(['Rövid beavatkozások', 'Vizsgálatok', 'Hosszabb beavatkozások', 'Rövid ügyintézés'])
        ->and($catalog)->toEqualCanonicalizing([
            'Rövid beavatkozások › Oltás' => 10,
            'Rövid beavatkozások › Karomvágás' => 10,
            'Vizsgálatok › Betegvizsgálat' => 20,
            'Hosszabb beavatkozások › Hosszabb beavatkozás' => 30,
            'Rövid ügyintézés › Gyógyszervásárlás' => 5,
            'Rövid ügyintézés › Székletminta leadása' => 5,
        ])
        ->and(Service::has('staff')->exists())->toBeFalse()
        ->and(Service::where('visibility', '!=', ServiceVisibility::Public)->exists())->toBeFalse()
        ->and(Service::where('approval_mode', '!=', ApprovalMode::Manual)->exists())->toBeFalse();
});

it('ismételt futtatásra nem duplikál, és nem hozza vissza az átnevezett elemet', function () {
    $this->seed(DatabaseSeeder::class);
    Service::where('name', 'Oltás')->sole()->update(['name' => 'Védőoltás']);
    Category::where('name', 'Rövid ügyintézés')->sole()->update(['name' => 'Ügyintézés']);

    $this->seed(DatabaseSeeder::class);

    expect(Category::count())->toBe(4)
        ->and(Service::count())->toBe(6)
        ->and(Service::where('name', 'Oltás')->exists())->toBeFalse()
        ->and(Category::where('name', 'Rövid ügyintézés')->exists())->toBeFalse();
});

it('meglévő katalógus mellett semmit nem tölt', function () {
    Category::factory()->create();

    $this->seed(DatabaseSeeder::class);

    expect(Category::count())->toBe(1)
        ->and(Service::count())->toBe(0);
});
