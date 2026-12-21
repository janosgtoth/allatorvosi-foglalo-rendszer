/**
 * A behívókijelző tiszta logikája (docs/MUSZAKI-TERV.md „Élő frissítés”). Az előnézet ezzel számolja
 * a képet; a valódi kijelző a szerver képét (DisplayBoard) rajzolja, és nextRefetchDelay múlva újra lekér.
 */
import type {
    CallEvent,
    DisplayState,
    DisplayStateResponse,
} from '@/types/foglalo';

/** Egy aktuális és legfeljebb három korábbi kód. */
export const DISPLAY_SLOTS = 4;

/**
 * Jegyenként a legutóbbi hívás dönt: ha az lejárt vagy visszavont, a jegy korábbi hívásai sem
 * látszanak. A maradék csökkenő eseménysorszám szerint, legfeljebb négy; az első a kiemelt kód.
 */
export function selectDisplayState(
    calls: readonly CallEvent[],
    nowMs: number,
): DisplayState {
    const latestByTicket = new Map<number, CallEvent>();

    for (const call of calls) {
        const seen = latestByTicket.get(call.ticketId);

        if (!seen || call.sequence > seen.sequence) {
            latestByTicket.set(call.ticketId, call);
        }
    }

    const [current = null, ...history] = [...latestByTicket.values()]
        .filter((call) => !call.withdrawn && Date.parse(call.expiresAt) > nowMs)
        .sort((a, b) => b.sequence - a.sequence)
        .slice(0, DISPLAY_SLOTS);

    return { current, history };
}

/** A következő lejárat (ms), amikor a kijelzőnek új hívás nélkül is újra kell rajzolnia. */
export function nextRedrawAt(state: DisplayState): number | null {
    const expiries = [state.current, ...state.history]
        .filter((call) => call !== null)
        .map((call) => Date.parse(call.expiresAt));

    return expiries.length > 0 ? Math.min(...expiries) : null;
}

/**
 * Ennyi ms múlva kell újra lekérni a szerver állapotát, hogy a legkorábbi kód lejáratkor eltűnjön.
 * Csak a szerver két idejéből számol: a tablet órája nem számít.
 */
export function nextRefetchDelay(
    response: DisplayStateResponse,
): number | null {
    const expiresAt = nextRedrawAt(response);

    return expiresAt === null
        ? null
        : Math.max(0, expiresAt - Date.parse(response.now));
}
