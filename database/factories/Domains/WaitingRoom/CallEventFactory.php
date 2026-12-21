<?php

namespace Database\Factories\Domains\WaitingRoom;

use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\CallKind;
use App\Domains\WaitingRoom\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CallEvent>
 */
class CallEventFactory extends Factory
{
    protected $model = CallEvent::class;

    private static int $lastSequence = 0;

    /**
     * Első hívás most, cél nélkül. A sorszám nő, és a már tárolt hívások fölött marad.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        self::$lastSequence = max(self::$lastSequence, (int) CallEvent::query()->max('sequence')) + 1;

        return [
            'ticket_id' => Ticket::factory(),
            'sequence' => self::$lastSequence,
            'kind' => CallKind::Call,
            'staff_id' => Staff::factory(),
            'destination' => null,
            'called_at' => now(),
        ];
    }
}
