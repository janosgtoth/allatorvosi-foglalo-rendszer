import { expect, test } from 'vite-plus/test';
import {
    createRequestKey,
    REQUEST_KEY_TTL_MS,
} from '@/pages/Sorszam/request-key';

test('nyugtázásig ugyanazt a kulcsot adja, hiba utáni újrapróbálásnál is', () => {
    const requestKey = createRequestKey();
    const first = requestKey.current();

    // A hálózati hiba nem nyugtáz: a következő próbálkozás ugyanazzal a kulccsal megy.
    expect(requestKey.current()).toBe(first);
    expect(first).toMatch(
        /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/,
    );
});

test('nyugtázás után új kulcsot ad', () => {
    const requestKey = createRequestKey();
    const first = requestKey.current();

    requestKey.acknowledge();

    expect(requestKey.current()).not.toBe(first);
});

test('a kulcs rövid életű: lejárat után a következő gazdi új kulcsot kap', () => {
    let clock = 0;
    const requestKey = createRequestKey(undefined, () => clock);
    const first = requestKey.current();

    // Gyors újrapróbálás: ugyanaz a kulcs, a szerver ugyanazt a jegyet adja.
    clock = REQUEST_KEY_TTL_MS - 1;
    expect(requestKey.current()).toBe(first);

    clock = REQUEST_KEY_TTL_MS;
    expect(requestKey.current()).not.toBe(first);
});
