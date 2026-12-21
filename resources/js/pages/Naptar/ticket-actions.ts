/**
 * A várólista jegyműveletei a szerveren (POST /jegyek/{id}/{muvelet}). A szerver dönt az
 * állapotról és a hívásgazdáról; ütközésnél a hiba toastként jelenik meg.
 */
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { perform } from '@/routes/staff/tickets';
import type { QueueTicket, StaffAction } from '@/types/foglalo';

const TICKET_ACTION_SLUGS = {
    call: 'behivas',
    repeat: 'ismetles',
    requeue: 'vissza-a-sorba',
    start: 'ellatas-kezdete',
    finish: 'ellatas-vege',
    void: 'ervenytelenites',
} as const;

/**
 * A behívandó várakozó jegy. Kijelölés nélkül a saját, különben az első várakozó. Ha a kijelölt jegy már nem
 * vár, nincs csendes csere másik gazdira: undefined, és a behívó gomb eltűnik.
 */
export function selectedWaitingTicket(
    queue: QueueTicket[],
    selectedId: number | null,
): QueueTicket | undefined {
    const waiting = queue.filter((t) => t.status === 'waiting');

    if (selectedId !== null) {
        return waiting.find((t) => t.id === selectedId);
    }

    return waiting.find((t) => t.isOwn) ?? waiting[0];
}

export function performTicketAction(action: StaffAction): void {
    if (!('ticketId' in action)) {
        return;
    }

    const body =
        action.type === 'call'
            ? { destination: action.destination }
            : action.type === 'void'
              ? { reason: action.reason }
              : {};

    router.post(
        perform.url({
            ticket: action.ticketId,
            action: TICKET_ACTION_SLUGS[action.type],
        }),
        body,
        {
            preserveScroll: true,
            only: ['queue', 'day', 'now'],
            onError: (errors) => {
                const message = Object.values(errors)[0];

                if (message) {
                    toast.error(message);
                }
            },
        },
    );
}
