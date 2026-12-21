import { expect, test } from 'vite-plus/test';
import { clockAt } from '@/lib/device-status';

test('az Eszközök órája új serverNow-tól újraindul, a régi eltelt időt nem adja hozzá', () => {
    const opened = '2027-01-13T10:00:00+01:00';
    const paired = '2027-01-13T10:11:00+01:00';
    const elevenMinutes = 11 * 60_000;

    expect(clockAt(opened, { serverNow: opened, ms: elevenMinutes })).toBe(
        Date.parse(paired),
    );
    // A párosítás új serverNow-t hoz: az óra 10:11, nem 10:22.
    expect(clockAt(paired, { serverNow: opened, ms: elevenMinutes })).toBe(
        Date.parse(paired),
    );
    expect(clockAt(paired, { serverNow: paired, ms: 1000 })).toBe(
        Date.parse(paired) + 1000,
    );
});
