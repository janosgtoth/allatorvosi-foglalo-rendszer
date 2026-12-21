<?php

use Illuminate\Support\Facades\File;

it('a megjelenő szövegek és a demóadat nem hivatkoznak recepcióra (nincs recepció, Q1)', function () {
    $mentions = collect(['resources/js/pages', 'resources/js/demo', 'resources/views', 'app', 'lang', 'routes', 'database/seeders'])
        ->flatMap(fn (string $directory): array => File::allFiles(base_path($directory)))
        ->filter(fn (SplFileInfo $file): bool => str_contains(mb_strtolower($file->getContents()), 'recepci'))
        ->map(fn (SplFileInfo $file): string => $file->getPathname())
        ->values()
        ->all();

    expect($mentions)->toBe([]);
});
