<?php

use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketSource;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Str;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

// Két valódi folyamat és kapcsolat (runConcurrently): a RefreshDatabase tranzakcióját nem látnák. A végén üres adatbázis.
uses(DatabaseTruncation::class);

afterEach(function () {
    $this->truncateDatabaseTables();
});

it('két egyidejű kérés ugyanazzal a kulccsal pontosan egy jegyet ad', function () {
    $requestKey = (string) Str::uuid();
    $issue = fn () => app(TicketIssuer::class)->issueWalkIn(TicketSource::Kiosk, $requestKey)->code;

    [$first, $second] = runConcurrently($issue, $issue);

    expect($second)->toBe($first)
        ->and(Ticket::count())->toBe(1);
});

it('két egyidejű kérés különböző kulccsal két jegyet ad, két különböző kóddal, akkor is, ha ugyanazt húzzák', function () {
    // Azonos mag: mindkét folyamat ugyanazt a kódot húzza először, a vesztes a következővel próbálkozik.
    $issue = fn () => (new TicketIssuer(new Randomizer(new Xoshiro256StarStar(42))))
        ->issueWalkIn(TicketSource::Kiosk, (string) Str::uuid())->code;

    [$first, $second] = runConcurrently($issue, $issue);

    $preview = new Randomizer(new Xoshiro256StarStar(42));
    $firstTwoDraws = [$preview->getBytesFromString(Ticket::CODE_ALPHABET, 4), $preview->getBytesFromString(Ticket::CODE_ALPHABET, 4)];

    expect($second)->not->toBe($first)
        ->and(collect([$first, $second])->sort()->values()->all())->toBe(collect($firstTwoDraws)->sort()->values()->all())
        ->and(Ticket::count())->toBe(2);
});
