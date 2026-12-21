# Docker-környezet

- A gépen nincs PHP és composer. Minden PHP-, Artisan-, Pint-, Pest- és composer-parancs a futó `app` konténerben fusson, például `docker compose exec app php artisan test --compact` vagy `docker compose exec app vendor/bin/pint --dirty --format agent`.
- A Node-parancsok (`npm`, `npx`, `vp`) a `vite` konténerben futnak, például `docker compose exec vite npm run build` vagy `docker compose exec vite npm run types:check`.
- A `vendor/` és a `node_modules/` named volume-ban van, a hoston nem látszik.
- A tesztek csak a `foglalo_test` adatbázist használhatják. Soha ne futtass `docker compose down -v`-t.
- Telepítés (Laravel Cloud vagy más éles szerver) külön feladat, itt nem végezhető.
