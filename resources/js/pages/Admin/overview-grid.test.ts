import { expect, test } from 'vite-plus/test';
import { demoAt } from '@/demo/clinic';
import { appointmentCirmi, staffDayMinta } from '@/demo/naptar';
import {
    atMinute,
    checkPick,
    dayGridBounds,
    minuteAt,
    normalizePick,
} from '@/pages/Admin/overview-grid';

test('a műszak nélküli nap vizitje is a rácsba kerül', () => {
    const noShift = {
        ...staffDayMinta,
        shift: null,
        rows: [{ kind: 'appointment' as const, appointment: appointmentCirmi }],
    };

    expect(dayGridBounds([noShift])).toEqual({ start: 16 * 60, end: 17 * 60 });
});

test('a műszakon kívüli vizit kitágítja a rácsot', () => {
    const early = {
        ...staffDayMinta,
        rows: [
            {
                kind: 'appointment' as const,
                appointment: {
                    ...appointmentCirmi,
                    startsAt: demoAt('14:20'),
                    endsAt: demoAt('14:30'),
                },
            },
        ],
    };

    expect(dayGridBounds([early])).toEqual({ start: 14 * 60, end: 19 * 60 });
});

test('se műszak, se sor: nincs rács', () => {
    expect(dayGridBounds([{ ...staffDayMinta, shift: null, rows: [] }])).toBe(
        null,
    );
});

const at = (time: string) =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3));

test('képpont → perc: arányos, a rács határaira vágva', () => {
    // 16:00–19:00 rács 720 px magas: 4 px = 1 perc.
    expect(minuteAt(180, 720, at('16:00'), at('19:00'))).toBe(at('16:45'));
    expect(minuteAt(-20, 720, at('16:00'), at('19:00'))).toBe(at('16:00'));
    expect(minuteAt(900, 720, at('16:00'), at('19:00'))).toBe(at('19:00'));
});

test('a húzás iránya mindegy, a kezdés lefelé, a vég a legközelebbi 5 percre kerekít, legalább 5 perc', () => {
    const expected = { start: at('18:20'), end: at('18:45') };

    expect(normalizePick(at('18:23'), at('18:44'))).toEqual(expected);
    expect(normalizePick(at('18:44'), at('18:23'))).toEqual(expected);
    expect(normalizePick(at('18:21'), at('18:22'))).toEqual({
        start: at('18:20'),
        end: at('18:25'),
    });
});

test('a kijelölés a szabad sorba vagy a belső sávba esik, különben az okát adja', () => {
    const rows = staffDayMinta.rows;
    const check = (from: string, to: string, now: string | null = null) =>
        checkPick(rows, at(from), at(to), now === null ? null : at(now));

    expect(check('18:20', '18:45')).toEqual({ zone: rows[5] });
    expect(check('17:10', '17:40')).toEqual({ zone: rows[3] });
    expect(check('18:10', '18:30')).toEqual({
        error: 'Ebben az időben már van vizit.',
    });
    expect(check('16:45', '16:50')).toEqual({
        error: 'Ez az idő szünetbe esik.',
    });
    expect(check('17:50', '18:00')).toEqual({ zone: rows[3] });
    expect(check('18:50', '19:10')).toEqual({
        error: 'Ez az idő a műszakon kívül esik.',
    });
    expect(check('18:30', '18:45', '18:35')).toEqual({
        error: 'Elmúlt időpontra nem lehet foglalni.',
    });
});

test('a belső sáv határán átnyúló kijelölést elutasítja', () => {
    const rows = [
        {
            kind: 'free' as const,
            startsAt: demoAt('16:00'),
            endsAt: demoAt('17:00'),
        },
        {
            kind: 'internal_window' as const,
            startsAt: demoAt('17:00'),
            endsAt: demoAt('18:00'),
            label: 'Kisműtét',
            free: true,
        },
    ];

    expect(checkPick(rows, at('16:50'), at('17:10'), null)).toEqual({
        error: 'A belső sávba csak a sávon belüli időpont foglalható.',
    });
});

test('a perc ISO-időpontja a nap eltolásával', () => {
    expect(atMinute(demoAt('16:00'), at('18:45'))).toBe(demoAt('18:45'));
});
