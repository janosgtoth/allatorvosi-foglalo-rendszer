<?php

use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketActions;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Validation\ValidationException;

// Két valódi folyamat és kapcsolat (runConcurrently): a RefreshDatabase tranzakcióját nem látnák. A végén üres adatbázis.
uses(DatabaseTruncation::class);

beforeEach(function () {
    $this->userA = User::factory()->staff()->create();
    Staff::factory()->for($this->userA)->create();
    $this->userB = User::factory()->staff()->create();
    Staff::factory()->for($this->userB)->create();
});

afterEach(function () {
    $this->truncateDatabaseTables();
});

/** A hívás eredménye a gyerekfolyamatból: 'ok' vagy a magyar hibaüzenet. */
function callConcurrently(Ticket $ticket, User $user): Closure
{
    return function () use ($ticket, $user): string {
        try {
            app(TicketActions::class)->call($ticket, $user, null);

            return 'ok';
        } catch (ValidationException $exception) {
            return $exception->getMessage();
        }
    };
}

it('A és B egyszerre hívja ugyanazt a jegyet: pontosan egy siker, egy hívás', function () {
    foreach (range(1, 3) as $round) {
        $ticket = Ticket::factory()->waiting()->create();

        $results = runConcurrently(callConcurrently($ticket, $this->userA), callConcurrently($ticket, $this->userB));

        expect($results)->toEqualCanonicalizing(['ok', 'Ezt a jegyet közben más munkatárs hívta be.'])
            ->and($ticket->callEvents()->count())->toBe(1)
            ->and($ticket->fresh()->assigned_staff_id)->toBe($ticket->callEvents()->sole()->staff_id);
    }
});

it('A és B egyszerre hív két különböző jegyet: mindkettő sikerül, egymást követő sorszámmal, nem csökkenő idővel', function () {
    foreach (range(1, 3) as $round) {
        CallEvent::query()->delete();
        $first = Ticket::factory()->waiting()->create();
        $second = Ticket::factory()->waiting()->create();

        $results = runConcurrently(callConcurrently($first, $this->userA), callConcurrently($second, $this->userB));

        [$lower, $higher] = CallEvent::orderBy('sequence')->get()->all();
        expect($results)->toBe(['ok', 'ok'])
            ->and($higher->sequence)->toBe($lower->sequence + 1)
            ->and($higher->called_at->greaterThanOrEqualTo($lower->called_at))->toBeTrue();
    }
});
