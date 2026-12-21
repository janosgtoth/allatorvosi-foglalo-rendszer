import { uuid } from '@/lib/uuid';

/** A kulcs ennyi ideig él: elég a kérés időkorlátjához és egy gyors újrapróbáláshoz, de a következő gazdihoz nem ér el. */
export const REQUEST_KEY_TTL_MS = 20_000;

/**
 * A kódkérés ismételhető kulcsa. Nyugtázásig és legfeljebb REQUEST_KEY_TTL_MS-ig ugyanaz marad, így a
 * szerver az ugyanarra a koppintásra adott jegyet adja vissza; utána új jön. Csak memóriában él:
 * újratöltés után a következő gazdi sem kaphatja meg az előző kódot.
 */
export function createRequestKey(
    generate: () => string = uuid,
    now: () => number = Date.now,
) {
    let key: { value: string; createdAt: number } | null = null;

    return {
        current: (): string => {
            if (key === null || now() - key.createdAt >= REQUEST_KEY_TTL_MS) {
                key = { value: generate(), createdAt: now() };
            }

            return key.value;
        },
        acknowledge: (): void => {
            key = null;
        },
    };
}
