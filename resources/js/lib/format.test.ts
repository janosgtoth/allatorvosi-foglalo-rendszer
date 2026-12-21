import { expect, test } from 'vite-plus/test';
import {
    formatDate,
    formatDay,
    formatDuration,
    formatOnWeekday,
    formatShortDay,
    formatTime,
    formatTimeRange,
    formatWaiting,
    isOverdue,
    upperFirst,
    waitTier,
} from '@/lib/format';

test('budapesti helyi napot és időt ír, a futtató időzónájától függetlenül', () => {
    expect(formatDay('2027-01-13')).toBe('január 13., szerda');
    expect(formatDate('2027-01-13T16:00:00+01:00')).toBe(
        '2027. január 13., szerda',
    );
    // 23:30 UTC már másnap 00:30 Budapesten.
    expect(formatDay('2027-01-13T23:30:00Z')).toBe('január 14., csütörtök');
    expect(formatTime('2027-01-13T08:05:00Z')).toBe('09:05');
    expect(
        formatTimeRange(
            '2027-01-13T16:00:00+01:00',
            '2027-01-13T16:30:00+01:00',
        ),
    ).toBe('16:00–16:30');
    // Nyári időszámítás: UTC+2.
    expect(formatTime('2027-07-01T14:00:00Z')).toBe('16:00');
    expect(upperFirst(formatDay('2027-01-13'))).toBe('Január 13., szerda');
    expect(formatOnWeekday('2027-01-14')).toBe('csütörtökön');
    expect(formatShortDay('2027-01-15')).toBe('jan. 15.');
});

test('időtartam és várakozás magyarul', () => {
    expect(formatDuration(10)).toBe('10 perc');
    expect(formatDuration(60)).toBe('1 óra');
    expect(formatDuration(90)).toBe('1 óra 30 perc');

    const now = '2027-01-13T16:06:00+01:00';
    expect(formatWaiting('2027-01-13T16:00:00+01:00', now)).toBe('vár 6 perce');
    expect(formatWaiting('2027-01-13T16:05:40+01:00', now)).toBe(
        'vár kevesebb mint 1 perce',
    );
    expect(formatWaiting('2027-01-13T15:01:00+01:00', now)).toBe(
        'vár 1 óra 5 perce',
    );
    expect(formatWaiting('2027-01-13T15:06:00+01:00', now)).toBe('vár 1 órája');
});

test('előjegyzésnél 15 percnél nagyobb csúszás a tervezett kezdéstől, késve érkezőnél az érkezéstől', () => {
    const planned = '2027-01-13T10:00:00+01:00';

    // Korán érkezett: 9:40 óta vár, de csak 10:15 után késés.
    expect(
        isOverdue(
            planned,
            '2027-01-13T09:40:00+01:00',
            '2027-01-13T10:15:00+01:00',
        ),
    ).toBe(false);
    expect(
        isOverdue(
            planned,
            '2027-01-13T09:40:00+01:00',
            '2027-01-13T10:16:00+01:00',
        ),
    ).toBe(true);
    // Késve érkezett 10:20-kor: az érkezéstől számít.
    expect(
        isOverdue(
            planned,
            '2027-01-13T10:20:00+01:00',
            '2027-01-13T10:30:00+01:00',
        ),
    ).toBe(false);
    // Előjegyzés nélküli jegynél nincs tervezett kezdés.
    expect(
        isOverdue(
            null,
            '2027-01-13T09:00:00+01:00',
            '2027-01-13T10:30:00+01:00',
        ),
    ).toBe(false);
});

test('háromlépcsős várakozási skála határai', () => {
    expect(waitTier(0)).toBe('short');
    expect(waitTier(14)).toBe('short');
    expect(waitTier(15)).toBe('medium');
    expect(waitTier(29)).toBe('medium');
    expect(waitTier(30)).toBe('long');
});
