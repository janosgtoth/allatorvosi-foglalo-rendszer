import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import {
    connectionStatus,
    createLiveReloader,
    displayFailure,
    POLL_MS,
} from '@/lib/live-status';
import type { LiveReloader } from '@/lib/live-status';

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

/** Kézzel lezárható újraolvasás: a teszt dönti el, mikor és mivel válaszol a szerver. */
function fakeServer() {
    const pending: ((ok: boolean) => void)[] = [];
    const reload = vi.fn(
        () => new Promise<boolean>((resolve) => pending.push(resolve)),
    );
    const answer = async (ok = true) => {
        pending.shift()?.(ok);
        await vi.advanceTimersByTimeAsync(0);
    };

    /** Élő csatornára kapcsol, és lezárja a csatlakozás újraolvasását; a számláló nulláról indul. */
    const connect = async (reloader: LiveReloader) => {
        reloader.setChannelLive(true);
        expect(reload).toHaveBeenCalledTimes(1);
        await answer();
        reload.mockClear();
    };

    return { reload, answer, connect };
}

test('jelzés: egy újratöltés', async () => {
    const { reload, answer, connect } = fakeServer();
    const reloader = createLiveReloader(reload, () => {});
    await connect(reloader);

    reloader.request();
    await answer();

    expect(reload).toHaveBeenCalledTimes(1);
});

test('három gyors jelzés: legfeljebb két újratöltés, egyszerre egy', async () => {
    const { reload, answer, connect } = fakeServer();
    const reloader = createLiveReloader(reload, () => {});
    await connect(reloader);

    reloader.request();
    reloader.request();
    reloader.request();
    expect(reload).toHaveBeenCalledTimes(1);

    await answer();
    expect(reload).toHaveBeenCalledTimes(2);

    await answer();
    expect(reload).toHaveBeenCalledTimes(2);
});

test('a csatorna kiesésekor és visszatérésekor újratölt; kiesve 5 másodpercenként lekérdez, élőn nem', async () => {
    const { reload, answer, connect } = fakeServer();
    const reloader = createLiveReloader(reload, () => {});
    await connect(reloader);

    reloader.setChannelLive(false);
    expect(reload).toHaveBeenCalledTimes(1);
    await answer();

    await vi.advanceTimersByTimeAsync(POLL_MS);
    expect(reload).toHaveBeenCalledTimes(2);
    await answer();

    reloader.setChannelLive(true);
    expect(reload).toHaveBeenCalledTimes(3);
    await answer();

    await vi.advanceTimersByTimeAsync(POLL_MS * 3);
    expect(reload).toHaveBeenCalledTimes(3);
});

test('élő csatorna mellett is lekérdez, amíg a szerver nem válaszol', async () => {
    const { reload, answer, connect } = fakeServer();
    const outcomes: boolean[] = [];
    const reloader = createLiveReloader(reload, (ok) => outcomes.push(ok));
    await connect(reloader);
    outcomes.length = 0;

    reloader.request();
    await answer(false);
    await vi.advanceTimersByTimeAsync(POLL_MS);
    expect(reload).toHaveBeenCalledTimes(2);
    await answer(true);

    await vi.advanceTimersByTimeAsync(POLL_MS * 2);
    expect(reload).toHaveBeenCalledTimes(2);
    expect(outcomes).toEqual([false, true]);
});

test('a kijelző a csatornától függetlenül 5 másodpercenként lekérdez; leállítás után nem', async () => {
    const { reload, answer, connect } = fakeServer();
    const reloader = createLiveReloader(reload, () => {}, true);
    await connect(reloader);

    await vi.advanceTimersByTimeAsync(POLL_MS);
    expect(reload).toHaveBeenCalledTimes(1);
    await answer();

    reloader.stop();
    await vi.advanceTimersByTimeAsync(POLL_MS * 2);
    expect(reload).toHaveBeenCalledTimes(1);
});

test('hálózati hiba: offline; a következő siker: online, illetve újracsatlakozás', () => {
    expect(connectionStatus(true, false, 'online')).toBe('offline');
    expect(connectionStatus(false, false, 'online')).toBe('offline');
    expect(connectionStatus(true, true, 'offline')).toBe('online');
    expect(connectionStatus(false, true, 'online')).toBe('reconnecting');
});

test('az első esemény előtt a szerver kezdőértéke marad', () => {
    expect(connectionStatus(false, null, 'online')).toBe('online');
    expect(connectionStatus(true, null, 'offline')).toBe('online');
});

test('kijelző: 401 a párosító képernyőre visz, más hiba offline', () => {
    expect(displayFailure(401)).toBe('unpaired');
    expect(displayFailure(403)).toBe('offline');
    expect(displayFailure(500)).toBe('offline');
    expect(displayFailure(undefined)).toBe('offline');
});
