import { expect, test } from 'vite-plus/test';
import {
    applyPolledState,
    kioskStateFrom,
    shouldPollKiosk,
} from '@/pages/Sorszam/kiosk-poll';

test('kész, szünet, zárva és kapcsolathiba közben kérdez, kódkérés és kód alatt nem', () => {
    expect(
        (['ready', 'paused', 'closed', 'offline'] as const).map(
            shouldPollKiosk,
        ),
    ).toEqual([true, true, true, true]);
    expect(
        (['issuing', 'issued', 'unpaired'] as const).map(shouldPollKiosk),
    ).toEqual([false, false, false]);
});

test('a szerver válaszából jön a képernyő: 401 → nem párosított, más hiba → nincs kapcsolat', async () => {
    const paused = { kind: 'paused', message: 'Ebédszünet.' };

    expect(
        await kioskStateFrom(() =>
            Promise.resolve({ data: JSON.stringify(paused) }),
        ),
    ).toEqual(paused);
    expect(
        await kioskStateFrom(() =>
            Promise.reject({ response: { status: 401 } }),
        ),
    ).toEqual({ kind: 'unpaired' });
    expect(
        await kioskStateFrom(() =>
            Promise.reject({ response: { status: 500 } }),
        ),
    ).toEqual({ kind: 'offline' });
    expect(
        await kioskStateFrom(() => Promise.reject(new TypeError('network'))),
    ).toEqual({ kind: 'offline' });
});

test('kódkérés közben érkező lekérdezés nem írja felül a képernyőt; a következő siker visszaállít', () => {
    const issued = {
        kind: 'issued',
        code: 'C4H9',
        resetAfterSeconds: 30,
    } as const;

    expect(applyPolledState({ kind: 'issuing' }, { kind: 'ready' })).toEqual({
        kind: 'issuing',
    });
    expect(applyPolledState(issued, { kind: 'ready' })).toBe(issued);
    expect(applyPolledState({ kind: 'offline' }, { kind: 'ready' })).toEqual({
        kind: 'ready',
    });
});
