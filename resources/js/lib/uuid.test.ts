import { afterEach, expect, test, vi } from 'vitest';
import { uuid } from '@/lib/uuid';

afterEach(() => {
    vi.unstubAllGlobals();
});

test('v4 alakú, egyedi kulcsot ad randomUUID nélkül is (sima HTTP, LAN-cím)', () => {
    vi.stubGlobal('crypto', {
        getRandomValues: globalThis.crypto.getRandomValues.bind(
            globalThis.crypto,
        ),
    });

    const first = uuid();

    expect(first).toMatch(
        /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/,
    );
    expect(uuid()).not.toBe(first);
});
