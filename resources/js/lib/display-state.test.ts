import { expect, test, vi } from 'vite-plus/test';
import { demoAt } from '@/demo/clinic';
import {
    atvetel05Events,
    atvetel05Expected,
    callEvents,
    DEMO_DISPLAY_NOW,
    displayActive,
} from '@/demo/waiting-room';
import {
    nextRedrawAt,
    nextRefetchDelay,
    selectDisplayState,
} from '@/lib/display-state';
import type { CallEvent } from '@/types/foglalo';

const at = (time: string) => Date.parse(demoAt(time));

function codes(calls: readonly CallEvent[], nowMs: number) {
    const state = selectDisplayState(calls, nowMs);

    return {
        current: state.current?.code ?? null,
        history: state.history.map((call) => call.code),
    };
}

test('ATVETEL 05: A–E hívása, majd C ismétlése', () => {
    expect(codes(atvetel05Events.slice(0, 5), at('10:04'))).toEqual(
        atvetel05Expected.afterE,
    );
    expect(codes(atvetel05Events, at('10:05'))).toEqual(
        atvetel05Expected.afterRepeatC,
    );
});

test('ATVETEL 05: a tízperces határ után a kód új hívás nélkül is eltűnik', () => {
    const state = selectDisplayState(atvetel05Events, at('10:05'));
    // B 10:01-kor hívták: 10:11-kor jár le, a kijelző ekkor rajzol újra.
    expect(nextRedrawAt(state)).toBe(at('10:11'));

    expect(codes(atvetel05Events, at('10:11') - 1)).toEqual(
        atvetel05Expected.afterRepeatC,
    );
    expect(codes(atvetel05Events, at('10:11'))).toEqual({
        current: 'M6X4',
        history: ['W3N7', 'R9T4'],
    });
    // C ismétlése (10:05) frissítette a lejáratot: E 10:14-kor már eltűnt, C még látszik.
    expect(codes(atvetel05Events, at('10:14'))).toEqual({
        current: 'M6X4',
        history: [],
    });

    const idle = selectDisplayState(atvetel05Events, at('10:15'));
    expect(idle).toEqual({ current: null, history: [] });
    expect(nextRedrawAt(idle)).toBeNull();
});

test('a visszavont vagy sorba visszatett jegy hívása nem látszik', () => {
    const [a, b, c, d, e, repeatC] = atvetel05Events;

    // E jegyét visszatették a sorba: D lesz a kiemelt.
    expect(codes([a, b, c, d, { ...e, withdrawn: true }], at('10:04'))).toEqual(
        {
            current: 'R9T4',
            history: ['M6X4', 'F7K3', 'C4H9'],
        },
    );
    // C ismétlés utáni visszavonása a korábbi C-hívást is elrejti.
    expect(
        codes([a, b, c, d, e, { ...repeatC, withdrawn: true }], at('10:05')),
    ).toEqual({ current: 'W3N7', history: ['R9T4', 'F7K3', 'C4H9'] });
});

test('a demó kijelzőképe ugyanebből a logikából jön', () => {
    expect(
        selectDisplayState(callEvents, Date.parse(DEMO_DISPLAY_NOW)),
    ).toEqual(displayActive);
});

test('a következő lekérés a szerver idejéből számol, a helyi óra nem számít', () => {
    const state = selectDisplayState(atvetel05Events, at('10:05'));
    const response = {
        ...state,
        now: new Date(at('10:11') - 1000).toISOString(),
    };

    expect(nextRefetchDelay(response)).toBe(1000);

    vi.useFakeTimers({ now: at('03:00') });
    expect(nextRefetchDelay(response)).toBe(1000);
    vi.useRealTimers();
});

test('üres állapotnál nincs lejárati lekérés', () => {
    expect(
        nextRefetchDelay({ current: null, history: [], now: demoAt('10:00') }),
    ).toBeNull();
});
