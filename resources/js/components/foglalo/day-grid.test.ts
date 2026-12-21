import { describe, expect, it } from 'vite-plus/test';
import type { Appointment } from '@/types/foglalo';
import { hiddenOnGrid, isOver, todayGridStart } from './day-grid';

describe('hiddenOnGrid', () => {
    it('a felszabadult idejű vizitet elrejti, a foglalót nem', () => {
        expect(hiddenOnGrid('cancelled', 'all')).toBe(true);
        expect(hiddenOnGrid('rejected', 'all')).toBe(true);
        expect(hiddenOnGrid('expired', 'pending')).toBe(true);
        expect(hiddenOnGrid('confirmed', 'all')).toBe(false);
        expect(hiddenOnGrid('no_show', 'all')).toBe(false);
    });

    it('az erre az állapotra szűrt Össznézetben mutatja', () => {
        expect(hiddenOnGrid('cancelled', 'cancelled')).toBe(false);
    });
});

describe('isOver', () => {
    const now = '2027-01-13T10:00:00+01:00';
    const visit = (endsAt: string, ticket: string | null = null): Appointment =>
        ({
            endsAt,
            ticket: ticket === null ? null : { status: ticket },
        }) as unknown as Appointment;

    it('a véget ért vizit lezajlott, a hátralévő és a most tartó nem', () => {
        expect(isOver(visit('2027-01-13T09:50:00+01:00'), now)).toBe(true);
        expect(isOver(visit('2027-01-13T10:00:00+01:00'), now)).toBe(true);
        expect(isOver(visit('2027-01-13T10:10:00+01:00'), now)).toBe(false);
    });

    it('csúszásnál folyamatban marad, amíg a gazdi a váróban vagy a rendelőben van', () => {
        const ended = '2027-01-13T09:50:00+01:00';

        expect(isOver(visit(ended, 'waiting'), now)).toBe(false);
        expect(isOver(visit(ended, 'called'), now)).toBe(false);
        expect(isOver(visit(ended, 'serving'), now)).toBe(false);
        expect(isOver(visit(ended, 'done'), now)).toBe(true);
        expect(isOver(visit(ended, 'reserved'), now)).toBe(true);
    });
});

describe('todayGridStart', () => {
    it('a jelen félórájától indul, az elmúlt idő nem látszik', () => {
        expect(todayGridStart(0, 10 * 60 + 39, [])).toBe(10 * 60 + 30);
        expect(todayGridStart(0, 10 * 60 + 30, [11 * 60])).toBe(10 * 60 + 30);
    });

    it('a még folyó vizit kezdetétől indul, ha az korábbi', () => {
        expect(todayGridStart(0, 10 * 60 + 39, [9 * 60 + 50])).toBe(
            9 * 60 + 30,
        );
    });

    it('a rendelési idő eleje előtt nem indul', () => {
        expect(todayGridStart(8 * 60, 6 * 60 + 15, [])).toBe(8 * 60);
    });
});
