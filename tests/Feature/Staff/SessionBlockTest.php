<?php

use Illuminate\Support\Facades\Route;

// 04/11 fordított versenye: a futó GET /nap nem írhatja felül egy közben lefutó művelet munkamenetét (flash-toast).
it('a napi nézet és a műveleti útvonalak munkamenetzárral futnak', function (string $name) {
    $route = Route::getRoutes()->getByName($name);

    expect($route->locksFor())->toBe(10)->and($route->waitsFor())->toBe(10);
})->with(['staff.day', 'staff.bookings.store', 'staff.appointments.perform', 'staff.tickets.perform']);
