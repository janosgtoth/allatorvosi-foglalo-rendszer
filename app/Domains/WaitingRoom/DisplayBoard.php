<?php

namespace App\Domains\WaitingRoom;

use Carbon\CarbonImmutable;

/**
 * A behívókijelző képe szerveroldalon (a TS selectDisplayState párja). Csak kód, célállomás és idők:
 * név, állatnév, panasz és foglalási idő nem kerül bele.
 */
class DisplayBoard
{
    /**
     * Ma hívott jegyenként a legutóbbi hívás, ha a jegy azóta nem került vissza a sorba, nem lett
     * érvénytelen, és nem járt le; csökkenő sorszám szerint egy aktuális és legfeljebb display_history előzmény.
     *
     * @return array{current: array<string, mixed>|null, history: array<int, array<string, mixed>>}
     */
    public function state(CarbonImmutable $now): array
    {
        $timezone = config('clinic.timezone');
        $visibleMinutes = (int) config('clinic.waiting_room.call_visible_minutes');

        // A legutóbbi hívás a legfrissebb is, ezért a lejárat és az állapot szűrése a DISTINCT ON előtt is helyes.
        $latestPerTicket = CallEvent::query()
            ->join('tickets', 'tickets.id', '=', 'call_events.ticket_id')
            ->selectRaw('distinct on (call_events.ticket_id) call_events.*, tickets.code')
            ->where('tickets.service_date', $now->setTimezone($timezone)->toDateString())
            ->whereNotIn('tickets.status', [TicketStatus::Waiting->value, TicketStatus::Void->value])
            ->where('call_events.called_at', '>', $now->subMinutes($visibleMinutes)->toIso8601String())
            ->orderBy('call_events.ticket_id')
            ->orderByDesc('call_events.sequence');

        $calls = CallEvent::query()
            ->fromSub($latestPerTicket, 'call_events')
            ->orderByDesc('sequence')
            ->limit(1 + (int) config('clinic.waiting_room.display_history'))
            ->get()
            ->map(fn (CallEvent $call): array => [
                'sequence' => $call->sequence,
                'ticketId' => $call->ticket_id,
                'code' => $call->getAttribute('code'),
                'destination' => $call->destination,
                'calledAt' => $call->called_at->setTimezone($timezone)->toIso8601String(),
                'expiresAt' => $call->called_at->addMinutes($visibleMinutes)->setTimezone($timezone)->toIso8601String(),
                'kind' => $call->kind->value,
            ])
            ->all();

        return ['current' => array_shift($calls), 'history' => $calls];
    }
}
