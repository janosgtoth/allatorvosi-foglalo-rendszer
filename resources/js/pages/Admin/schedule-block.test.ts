import { expect, test } from 'vite-plus/test';
import { stillOverlaps } from '@/pages/Admin/schedule-block';
import type { BlockForm } from '@/pages/Admin/schedule-block';
import type { ScheduleConflict } from '@/types/foglalo';

const conflict: ScheduleConflict = {
    appointmentId: 1,
    publicId: 'demo-utkozes',
    staffId: 7,
    startsAt: '2027-01-13T14:00:00+01:00',
    endsAt: '2027-01-13T14:30:00+01:00',
    serviceName: 'Kontroll',
    status: 'confirmed',
    reason: 'A műszakon kívül esik.',
};

const shift = (end: string): BlockForm => ({
    kind: 'shift_override',
    staffId: '7',
    firstDay: '2027-01-13',
    lastDay: '2027-01-13',
    start: '08:00',
    end,
    recurring: false,
    target: '',
});

test('a 14:00-s vizitet kizáró egyedi műszak ütközik', () => {
    expect(stillOverlaps(shift('12:00'), conflict)).toBe(true);
});

test('a 15:00-ig tágított egyedi műszak feloldja az ütközést', () => {
    expect(stillOverlaps(shift('15:00'), conflict)).toBe(false);
});

test('a hibás idejű szűkítő bejegyzésnél az ütközés marad', () => {
    expect(stillOverlaps(shift('15:0'), conflict)).toBe(true);
});

test('más napra tett egyedi műszak nem ütközik', () => {
    expect(
        stillOverlaps(
            {
                ...shift('12:00'),
                firstDay: '2027-01-14',
                lastDay: '2027-01-14',
            },
            conflict,
        ),
    ).toBe(false);
});
