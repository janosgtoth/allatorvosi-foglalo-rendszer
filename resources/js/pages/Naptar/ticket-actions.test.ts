import { expect, test, vi } from 'vite-plus/test';
import type { QueueTicket, StaffAction } from '@/types/foglalo';
import { performTicketAction, selectedWaitingTicket } from './ticket-actions';

const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ router: { post } }));

test.each<[StaffAction, string, Record<string, unknown>]>([
    [
        { type: 'call', ticketId: 7, destination: '2. rendelő' },
        '/jegyek/7/behivas',
        { destination: '2. rendelő' },
    ],
    [{ type: 'repeat', ticketId: 7 }, '/jegyek/7/ismetles', {}],
    [{ type: 'requeue', ticketId: 7 }, '/jegyek/7/vissza-a-sorba', {}],
    [{ type: 'start', ticketId: 7 }, '/jegyek/7/ellatas-kezdete', {}],
    [{ type: 'finish', ticketId: 7 }, '/jegyek/7/ellatas-vege', {}],
    [
        { type: 'void', ticketId: 7, reason: 'Elment.' },
        '/jegyek/7/ervenytelenites',
        { reason: 'Elment.' },
    ],
])('%o → %s', (action, url, body) => {
    post.mockClear();

    performTicketAction(action);

    expect(post).toHaveBeenCalledWith(
        url,
        body,
        expect.objectContaining({
            preserveScroll: true,
            only: ['queue', 'day', 'now'],
        }),
    );
});

test('a vizitműveletet nem küldi a jegyvégpontra', () => {
    post.mockClear();

    performTicketAction({ type: 'arrive', appointmentId: 3, publicId: 'x' });

    expect(post).not.toHaveBeenCalled();
});

function ticket(
    id: number,
    status: QueueTicket['status'],
    isOwn = false,
): QueueTicket {
    return {
        id,
        code: `K00${id}`,
        source: 'kiosk',
        status,
        waitingSince: '2027-01-13T16:00:00+01:00',
        plannedStart: null,
        isOwn,
        destination: null,
    };
}

test('kijelölés nélkül a saját, különben az első várakozó a behívandó', () => {
    expect(
        selectedWaitingTicket(
            [ticket(1, 'waiting'), ticket(2, 'waiting', true)],
            null,
        )?.id,
    ).toBe(2);
    expect(
        selectedWaitingTicket(
            [ticket(1, 'called', true), ticket(2, 'waiting')],
            null,
        )?.id,
    ).toBe(2);
});

test('a kijelölt jegy eltűnésekor nem vált csendben másikra', () => {
    const queue = [ticket(1, 'waiting', true), ticket(2, 'waiting')];

    expect(selectedWaitingTicket(queue, 2)?.id).toBe(2);
    expect(selectedWaitingTicket([queue[0]], 2)).toBeUndefined();
    expect(
        selectedWaitingTicket([queue[0], ticket(2, 'called')], 2),
    ).toBeUndefined();
});
