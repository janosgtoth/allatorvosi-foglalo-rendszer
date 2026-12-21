import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { RELOAD_TIMEOUT_MS, reloadDay } from './reload-day';

type ReloadOptions = {
    only: string[];
    onCancelToken: (token: { cancel: () => void }) => void;
    onFinish: () => void;
};

const reload = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ router: { reload, on: vi.fn() } }));

beforeEach(() => {
    vi.useFakeTimers();
    reload.mockReset();
});

afterEach(() => {
    vi.useRealTimers();
});

/** A szerver sosem válaszol; a megszakítás (mint az Inertiában) lefuttatja az onFinish-t. */
function hangingServer(): { cancel: ReturnType<typeof vi.fn> } {
    const cancel = vi.fn();
    reload.mockImplementation((options: ReloadOptions) => {
        options.onCancelToken({
            cancel: () => {
                cancel();
                options.onFinish();
            },
        });
    });

    return { cancel };
}

test('a függő kérelmeket, a foglalási kezdéseket és a megosztott riasztást is újraolvassa', async () => {
    reload.mockImplementation((options: ReloadOptions) => options.onFinish());

    await expect(reloadDay()).resolves.toBe(true);

    expect(reload.mock.calls[0][0].only).toEqual(
        expect.arrayContaining([
            'queue',
            'day',
            'now',
            'issuing',
            'pendingDays',
            'bookingOptions',
            'calendar',
            'pendingAlert',
            'displayStatus',
        ]),
    );
});

test('a beragadt újraolvasás az időkorlát után megszakad és hibának számít', async () => {
    const { cancel } = hangingServer();
    const result = reloadDay();

    await vi.advanceTimersByTimeAsync(RELOAD_TIMEOUT_MS - 1);
    expect(cancel).not.toHaveBeenCalled();

    await vi.advanceTimersByTimeAsync(1);
    expect(cancel).toHaveBeenCalledOnce();
    await expect(result).resolves.toBe(false);
});

test('az időben megérkező válasz után az időkorlát nem szakít meg semmit', async () => {
    const cancel = vi.fn();
    reload.mockImplementation((options: ReloadOptions) => {
        options.onCancelToken({ cancel });
        options.onFinish();
    });

    await expect(reloadDay()).resolves.toBe(true);
    await vi.advanceTimersByTimeAsync(RELOAD_TIMEOUT_MS * 2);

    expect(cancel).not.toHaveBeenCalled();
});
