import type { KioskState } from '@/types/foglalo';

/** A sorszámkiadó ilyen gyakran kérdezi a kódkiadás állapotát (GET /sorszam/allapot). */
export const KIOSK_POLL_MS = 30_000;

/** Kész, szünet, zárva és kapcsolathiba közben kérdez; kódkérés és a megjelenített kód alatt nem. */
export function shouldPollKiosk(kind: KioskState['kind']): boolean {
    return (
        kind === 'ready' ||
        kind === 'paused' ||
        kind === 'closed' ||
        kind === 'offline'
    );
}

/** A szerver válasza képernyővé: 401 (visszavont vagy ismeretlen eszköz) → nem párosított, más hiba → nincs kapcsolat. */
export async function kioskStateFrom(
    request: () => Promise<{ data: string }>,
): Promise<KioskState> {
    try {
        return JSON.parse((await request()).data) as KioskState;
    } catch (error) {
        return (error as { response?: { status: number } }).response?.status ===
            401
            ? { kind: 'unpaired' }
            : { kind: 'offline' };
    }
}

/** A lekérdezés eredménye csak akkor cseréli a képernyőt, ha közben nem indult kódkérés. */
export function applyPolledState(
    current: KioskState,
    polled: KioskState,
): KioskState {
    return shouldPollKiosk(current.kind) ? polled : current;
}
