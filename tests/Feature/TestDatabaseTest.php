<?php

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

it('a külön PostgreSQL teszt-adatbázist használja btree_gist kiterjesztéssel', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe(TestCase::TEST_DATABASE)
        ->and(DB::scalar("select count(*) from pg_extension where extname = 'btree_gist'"))->toBe(1);
});

it('megáll, ha a kapcsolat nem a teszt-adatbázisra mutat', function () {
    config(['database.connections.pgsql.database' => 'foglalo']);
    DB::purge('pgsql');

    expect(fn () => $this->ensureTestDatabase())->toThrow(RuntimeException::class);
});
