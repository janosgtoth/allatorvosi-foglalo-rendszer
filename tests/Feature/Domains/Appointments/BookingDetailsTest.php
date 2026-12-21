<?php

use App\Domains\Appointments\BookingDetails;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

function bookingDetailsErrors(array $input, bool $online = true): array
{
    return Validator::make($input, BookingDetails::rules($input, $online))->errors()->toArray();
}

it('új állatnál magyar hibaüzenettel kéri a fajt', function () {
    $errors = bookingDetailsErrors(['owner_name' => 'Teszt Elek', 'pet_name' => 'Bodri', 'returning' => false, 'email' => 'teszt@example.test']);

    expect($errors)->toBe(['species' => ['Az állatfaj megadása kötelező.']]);
});

it('visszatérő gazdinál nem kéri a fajt', function () {
    expect(bookingDetailsErrors(['owner_name' => 'Teszt Elek', 'pet_name' => 'Bodri', 'returning' => true, 'email' => 'teszt@example.test']))->toBe([]);
});

it('online foglalásnál kéri az e-mailt, kézi foglalásnál nem', function () {
    $input = ['owner_name' => 'Teszt Elek', 'pet_name' => 'Bodri', 'returning' => true];

    expect(bookingDetailsErrors($input))->toBe(['email' => ['Az e-mail-cím megadása kötelező.']])
        ->and(bookingDetailsErrors($input, online: false))->toBe([]);
});

it('online foglalásnál kéri a „Járt már nálunk?” választ, kézi foglalásnál nem', function () {
    $input = ['owner_name' => 'Teszt Elek', 'pet_name' => 'Bodri', 'returning' => null, 'email' => 'teszt@example.test'];

    expect(bookingDetailsErrors($input))->toHaveKey('returning')
        ->and(bookingDetailsErrors($input, online: false))->toBe([]);
});

it('az adatbázis sem enged faj nélküli új állatot', function () {
    BookingDetails::factory()->create(['returning' => false, 'species' => null]);
})->throws(QueryException::class, 'new_pet_needs_species');

it('a név, a kisállatnév és az e-mail törölhető, a faj és a panasz marad', function () {
    $details = BookingDetails::factory()->create(['optional_note' => 'Sántít.']);

    $details->forceFill(['owner_name' => null, 'pet_name' => null, 'email' => null, 'anonymized_at' => now()])->save();

    expect($details->fresh())
        ->owner_name->toBeNull()
        ->species->value->toBe('dog')
        ->optional_note->toBe('Sántít.')
        ->anonymized_at->not->toBeNull();
});
