import { expect, test } from 'vite-plus/test';
import { demoAt, services } from '@/demo/clinic';
import {
    DEMO_STAFF_NOW,
    appointmentCirmi,
    appointmentMogyoro,
    staffBookingOptions,
    staffDayMinta,
    staffDaysMintaLater,
} from '@/demo/naptar';
import { queueForMinta } from '@/demo/waiting-room';
import type { Appointment, QueueTicket, StaffAction } from '@/types/foglalo';
import { appointmentCommands } from '@/lib/staff-commands';
import type { CommandContext } from '@/lib/staff-commands';
import { applyDemoAction, pendingDays } from './demo-actions';
import type { DemoState } from './demo-actions';

const base: DemoState = {
    day: staffDayMinta,
    queue: queueForMinta,
    bookingOptions: staffBookingOptions,
};

function run(state: DemoState, ...actions: StaffAction[]): DemoState {
    return actions.reduce(
        (current, action) =>
            applyDemoAction(current, action, DEMO_STAFF_NOW, services).state,
        state,
    );
}

function appointment(state: DemoState, id: number): Appointment | undefined {
    const row = state.day.rows.find(
        (r) => r.kind === 'appointment' && r.appointment.id === id,
    );

    return row?.kind === 'appointment' ? row.appointment : undefined;
}

test('érkeztetés → behívás → ellátás → lezárás: a jegy és a foglalás együtt vált', () => {
    const arrived = run(base, {
        type: 'arrive',
        appointmentId: appointmentCirmi.id,
        publicId: appointmentCirmi.publicId,
    });
    const ticket = arrived.queue.find((t) => t.code === 'T8R3');
    expect(ticket).toMatchObject({
        status: 'waiting',
        isOwn: true,
        waitingSince: DEMO_STAFF_NOW,
    });

    const called = run(arrived, {
        type: 'call',
        ticketId: ticket!.id,
        destination: '2. rendelő',
    });
    expect(called.queue.find((t) => t.code === 'T8R3')?.destination).toBe(
        '2. rendelő',
    );
    expect(appointment(called, appointmentCirmi.id)?.ticket?.status).toBe(
        'called',
    );

    // Vissza a sorba: az eredeti érkezési idő megmarad.
    const requeued = run(called, { type: 'requeue', ticketId: ticket!.id });
    expect(requeued.queue.find((t) => t.code === 'T8R3')).toMatchObject({
        status: 'waiting',
        destination: null,
        waitingSince: DEMO_STAFF_NOW,
    });

    const done = run(
        requeued,
        { type: 'call', ticketId: ticket!.id, destination: null },
        { type: 'start', ticketId: ticket!.id },
        { type: 'finish', ticketId: ticket!.id },
    );
    expect(done.queue.some((t) => t.code === 'T8R3')).toBe(false);
    expect(appointment(done, appointmentCirmi.id)).toMatchObject({
        status: 'completed',
        ticket: { status: 'done' },
    });
});

test('elutasítás csökkenti a függő kérelmek számát, elfogadás kódot ad', () => {
    expect(pendingDays([base.day, ...staffDaysMintaLater])).toEqual([
        { date: '2027-01-13', count: 1 },
        { date: '2027-01-15', count: 2 },
        { date: '2027-01-20', count: 1 },
    ]);
    expect(
        pendingDays([
            run(base, {
                type: 'reject',
                appointmentId: appointmentMogyoro.id,
                publicId: appointmentMogyoro.publicId,
            }).day,
        ]),
    ).toEqual([]);

    const approved = appointment(
        run(base, {
            type: 'approve',
            appointmentId: appointmentMogyoro.id,
            publicId: appointmentMogyoro.publicId,
        }),
        appointmentMogyoro.id,
    );
    expect(approved?.status).toBe('confirmed');
    expect(approved?.ticket?.status).toBe('reserved');
});

test('kézi foglalás a belső sávba: a sáv foglalt lesz, a kezdés eltűnik a kínálatból', () => {
    const booked = run(base, {
        type: 'book',
        booking: {
            serviceId: 41,
            staffId: staffDayMinta.staff.id,
            requestKey: '1f6c2a3b-1111-4222-8333-000000000041',
            startsAt: demoAt('17:00'),
            details: {
                ownerName: 'Teszt Tamás',
                petName: 'Folti',
                returning: true,
                species: null,
                email: '',
                note: null,
            },
        },
    });
    const window = booked.day.rows.find((r) => r.kind === 'internal_window');

    expect(window?.kind === 'internal_window' && window.free).toBe(false);
    expect(booked.bookingOptions[41]).toEqual([]);
    expect(
        booked.day.rows.filter((r) => r.kind === 'appointment'),
    ).toHaveLength(4);
});

test('kézi foglalás szabad sávba: a szabad sor kettéválik', () => {
    const booked = run(base, {
        type: 'book',
        booking: {
            serviceId: 11,
            staffId: staffDayMinta.staff.id,
            requestKey: '1f6c2a3b-1111-4222-8333-000000000011',
            startsAt: demoAt('18:30'),
            details: {
                ownerName: 'Teszt Tamás',
                petName: 'Folti',
                returning: true,
                species: null,
                email: '',
                note: null,
            },
        },
    });
    const free = booked.day.rows.filter((r) => r.kind === 'free');

    expect(
        free.map((r) => r.kind === 'free' && [r.startsAt, r.endsAt]),
    ).toEqual([
        [demoAt('18:20'), demoAt('18:30')],
        [demoAt('18:40'), demoAt('19:00')],
    ]);
});

test('felajánlott műveletek az állapot szerint', () => {
    const ctx: CommandContext & { now: string; isToday: boolean } = {
        onAction: () => {},
        openDialog: () => {},
        destination: '',
        now: DEMO_STAFF_NOW,
        isToday: true,
    };
    const keys = (a: Appointment, isToday = true) =>
        appointmentCommands(a, undefined, { ...ctx, isToday }).map(
            (c) => c.key,
        );

    expect(keys(appointmentMogyoro)).toEqual([
        'approve',
        'reject',
        'reschedule',
        'cancel',
    ]);
    expect(keys(appointmentCirmi)).toEqual([
        'arrive',
        'no_show',
        'reschedule',
        'cancel',
    ]);
    // Más napon nincs érkeztetés, átfoglalni és lemondani lehet.
    expect(keys(appointmentCirmi, false)).toEqual(['reschedule', 'cancel']);
    // A „Nem jelent meg” csak a tervezett vég (16:40) után állítható.
    expect(
        appointmentCommands(appointmentCirmi, undefined, ctx)[1].disabledReason,
    ).toContain('16:40');
    expect(
        appointmentCommands(appointmentCirmi, undefined, {
            ...ctx,
            now: demoAt('16:40'),
        })[1].disabledReason,
    ).toBeNull();
});

test('lemondás csak függő vagy visszaigazolt vizitnél, a várólistán lévő jegy nélkül', () => {
    const ctx = {
        onAction: () => {},
        openDialog: () => {},
        destination: '',
        now: DEMO_STAFF_NOW,
        isToday: true,
    };
    // Az átfoglalás pontosan akkor látszik, amikor a lemondás.
    const hasCancel = (a: Appointment, queueTicket?: QueueTicket) => {
        const commandKeys = appointmentCommands(a, queueTicket, ctx).map(
            (c) => c.key,
        );
        expect(commandKeys.includes('reschedule')).toBe(
            commandKeys.includes('cancel'),
        );

        return commandKeys.includes('cancel');
    };
    const waitingTicket: QueueTicket = {
        id: 99,
        code: 'T8R3',
        source: 'appointment',
        status: 'waiting',
        waitingSince: DEMO_STAFF_NOW,
        plannedStart: appointmentCirmi.startsAt,
        isOwn: true,
        destination: null,
    };

    expect(hasCancel(appointmentMogyoro)).toBe(true);
    expect(hasCancel(appointmentCirmi)).toBe(true);
    expect(
        hasCancel(
            {
                ...appointmentCirmi,
                ticket: {
                    code: 'T8R3',
                    status: 'waiting',
                    arrivedAt: DEMO_STAFF_NOW,
                },
            },
            waitingTicket,
        ),
    ).toBe(false);
    expect(hasCancel({ ...appointmentCirmi, status: 'cancelled' })).toBe(false);
    expect(hasCancel({ ...appointmentCirmi, status: 'completed' })).toBe(false);
});

test('előnézet: a lemondás helyben lemondottra állítja a vizitet', () => {
    const cancelled = appointment(
        run(base, {
            type: 'cancel',
            appointmentId: appointmentCirmi.id,
            publicId: appointmentCirmi.publicId,
        }),
        appointmentCirmi.id,
    );

    expect(cancelled).toMatchObject({
        status: 'cancelled',
        ticket: { status: 'void' },
    });
});

test('előnézet: az átfoglalás helyben mozgatja a vizitet; visszaigazoltnál új kód, függőnél nincs jegy', () => {
    const moved = run(
        base,
        {
            type: 'reschedule',
            appointmentId: appointmentCirmi.id,
            publicId: appointmentCirmi.publicId,
            startsAt: demoAt('18:30'),
            staffId: appointmentCirmi.staffId,
        },
        {
            type: 'reschedule',
            appointmentId: appointmentMogyoro.id,
            publicId: appointmentMogyoro.publicId,
            startsAt: demoAt('18:40'),
            staffId: appointmentMogyoro.staffId,
        },
    );
    const cirmi = appointment(moved, appointmentCirmi.id);

    expect(cirmi).toMatchObject({
        status: 'confirmed',
        startsAt: demoAt('18:30'),
        ticket: { status: 'reserved' },
    });
    expect(cirmi?.ticket?.code).not.toBe(appointmentCirmi.ticket?.code);
    expect(appointment(moved, appointmentMogyoro.id)).toMatchObject({
        status: 'pending',
        startsAt: demoAt('18:40'),
        ticket: null,
    });
});
