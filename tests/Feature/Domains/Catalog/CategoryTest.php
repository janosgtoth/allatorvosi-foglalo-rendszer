<?php

use App\Domains\Catalog\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('háromszintű ágat enged', function () {
    $root = Category::factory()->create();
    $middle = Category::factory()->for($root, 'parent')->create();
    $leaf = Category::factory()->for($middle, 'parent')->create();

    expect($leaf->parent->parent->is($root))->toBeTrue();
});

it('elutasítja a körkörös szülőt', function (Closure $makeCycle) {
    $root = Category::factory()->create();
    $middle = Category::factory()->for($root, 'parent')->create();
    $leaf = Category::factory()->for($middle, 'parent')->create();

    try {
        $makeCycle($root, $leaf);
        $this->fail('A körkörös szülő mentése nem dobott hibát.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['parent_id' => [Category::CIRCULAR_PARENT_ERROR]])
            ->and($root->fresh()->parent_id)->toBeNull();
    }
})->with([
    'saját maga' => [fn (Category $root) => $root->update(['parent_id' => $root->id])],
    'saját leszármazottja' => [fn (Category $root, Category $leaf) => $root->update(['parent_id' => $leaf->id])],
]);
