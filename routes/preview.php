<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Előnézet kitalált demóadattal (/elonezet). Csak helyi környezetben töltődik be (routes/web.php).
 * Minden felület a saját routes/preview/<felület>.php fájlját szerkeszti; az ott felvett
 * útvonalak a "preview." névelőtagot kapják, és az index automatikusan listázza őket.
 */
Route::prefix('elonezet')->name('preview.')->group(function () {
    Route::get('/', function () {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'preview.')
                && $route->getName() !== 'preview.index'
                && in_array('GET', $route->methods(), true))
            ->map(fn (RoutingRoute $route): array => [
                'name' => $route->getName(),
                'uri' => '/'.$route->uri(),
                'component' => $route->defaults['component'] ?? null,
            ])
            ->sortBy('uri')
            ->values();

        return Inertia::render('Preview/Index', ['routes' => $routes]);
    })->name('index');

    Route::inertia('rendszer', 'Preview/System')->name('system');

    foreach (['gazdi', 'naptar', 'admin', 'sorszam', 'kijelzo', 'levelek'] as $surface) {
        require __DIR__."/preview/{$surface}.php";
    }
});
