import { expect, test } from 'vite-plus/test';
import {
    displayWarning,
    isDeviceOnline,
    OFFLINE_AFTER_MS,
} from './device-status';

const clock = Date.parse('2027-01-13T16:10:00+01:00');

test('két percnél frissebb jelentkezés online, attól kezdve offline', () => {
    expect(isDeviceOnline(null, clock)).toBe(false);
    expect(
        isDeviceOnline(
            new Date(clock - OFFLINE_AFTER_MS + 1).toISOString(),
            clock,
        ),
    ).toBe(true);
    expect(
        isDeviceOnline(new Date(clock - OFFLINE_AFTER_MS).toISOString(), clock),
    ).toBe(false);
});

test('a kijelző figyelmeztetése: nincs párosítva, nem jelentkezik, rendben', () => {
    expect(displayWarning({ paired: false, lastSeenAt: null }, clock)).toEqual({
        title: 'Nincs párosított kijelző.',
        text: 'A behívott kódot a váróteremben senki nem látja.',
    });
    expect(
        displayWarning(
            { paired: true, lastSeenAt: '2027-01-13T16:05:30+01:00' },
            clock,
        ),
    ).toEqual({
        title: 'A kijelző 4 perce nem jelentkezik (utolsó kapcsolat: 16:05).',
        text: 'A gazdit szóban is hívja.',
    });
    expect(
        displayWarning({ paired: true, lastSeenAt: null }, clock)?.title,
    ).toBe('A kijelző még nem jelentkezett.');
    expect(
        displayWarning(
            { paired: true, lastSeenAt: '2027-01-13T16:09:00+01:00' },
            clock,
        ),
    ).toBeNull();
});
