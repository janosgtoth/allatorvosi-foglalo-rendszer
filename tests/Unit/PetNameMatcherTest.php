<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\WaitingRoom\PetNameMatcher;
use App\Domains\WaitingRoom\Ticket;

/** Mentetlen jegy a kisállatnévvel, ahogy a vezérlő betöltve kapja (appointment.details). */
function petNameCandidate(string $petName): Ticket
{
    $details = (new BookingDetails)->forceFill(['pet_name' => $petName]);

    return (new Ticket)->setRelation('appointment', (new Appointment)->setRelation('details', $details));
}

test('a „Bodri” elfogadja a kisbetűt, az ékezetet, a szóközt és egy betű eltérést', function (string $given) {
    expect(PetNameMatcher::matches('Bodri', $given))->toBeTrue();
})->with(['Bodri', 'bodri ', '  BODRI', 'Bödri', 'Bodi', 'Bodrii', 'Bo dri']);

test('a „Mogyoró” ékezet és záró szóközök nélkül is egyezik', function (string $given) {
    expect(PetNameMatcher::matches('Mogyoró', $given))->toBeTrue();
})->with(['mogyoro', 'Mogyoró  ']);

test('két eltérés, más név, üres vagy csak szóköz nem egyezik', function (string $given) {
    expect(PetNameMatcher::matches('Bodri', $given))->toBeFalse();
})->with(['Bdi', 'Bodrika', 'Rex', '', '   ']);

test('a normalizálás kisbetűsít, ékezetet vesz le és szóközt rendez', function () {
    expect(PetNameMatcher::normalize("  Kis   Bödri\t"))->toBe('kis bodri');
});

test('a jelöltnél a tűrés dönt; jelölt vagy név nélkül nincs találat', function () {
    $bodri = petNameCandidate('Bodri');

    expect(PetNameMatcher::pick($bodri, 'Bodr'))->toBe($bodri)
        ->and(PetNameMatcher::pick($bodri, 'Rex'))->toBeNull()
        ->and(PetNameMatcher::pick(null, 'Bodri'))->toBeNull()
        ->and(PetNameMatcher::pick(petNameCandidate(''), ''))->toBeNull();
});
