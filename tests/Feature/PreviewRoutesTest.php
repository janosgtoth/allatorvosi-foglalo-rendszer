<?php

test('a demóadatos előnézet helyi környezeten kívül nem érhető el', function (string $uri) {
    expect(app()->isLocal())->toBeFalse();

    $this->get($uri)->assertNotFound();
})->with([
    '/elonezet',
    '/elonezet/rendszer',
    '/elonezet/naptar',
    '/elonezet/naptar/elbiralas',
    '/elonezet/kijelzo',
    '/elonezet/kijelzo/aktiv',
    '/elonezet/kijelzo/nem-parositott',
    '/elonezet/kijelzo/sorozat',
    '/elonezet/sorszam/alap',
    '/elonezet/sorszam/zarva',
    '/elonezet/sorszam/parositas-hiba',
    '/elonezet/gazdi',
    '/elonezet/gazdi/erkezes-lejart',
    '/elonezet/admin/osszesites',
]);

test('a demó űrlapjai helyi környezeten kívül sem fogadnak adatot', function () {
    $this->post('/elonezet/gazdi/adatok')->assertNotFound();
});
