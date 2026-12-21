/**
 * DEMÓ – kitalált adatok, kizárólag az előnézethez. Közös várólista, kijelző, sorszámkiadó.
 * A váróterembe szánt adatban (kijelző, sorszámkiadó) nincs név, állatnév, panasz vagy pontos
 * foglalási idő. A QR-ról kért jegy panasza csak a személyzeti várólistán látszik.
 *
 * Idővonal, 2027. január 13.:
 * 15:20 D6W9 kódkérés · 15:28 H3N6 megérkezett (dr. Próba Péter vizitje) · 15:40 N8T3 és
 * 15:47 P5R2 kódkérés · 15:58 W6H3 kódkérés QR-ról · 16:00 K7M4 megérkezett (Bodri) ·
 * 16:03 D6W9 behívva → 1. rendelő (dr. Próba Péter) · 16:05 N8T3 behívva → 2. rendelő
 * (dr. Minta Anna) · 16:06 a munkatársi pillanatkép · 16:08 P5R2 → 1. rendelő · 16:11 K7M4 → 2. rendelő · 16:12 a kijelző pillanatképe.
 */
import { demoAddMinutes, demoAt } from '@/demo/clinic';
import type {
    CallEvent,
    DisplayState,
    KioskState,
    QueueTicket,
} from '@/types/foglalo';

/** Közös várólista dr. Minta Anna szemével, 16:06-kor (DEMO_STAFF_NOW). */
export const queueForMinta: QueueTicket[] = [
    {
        id: 1,
        code: 'K7M4',
        source: 'appointment',
        status: 'waiting',
        waitingSince: demoAt('16:00'),
        plannedStart: demoAt('16:00'),
        isOwn: true,
        destination: null,
    },
    {
        id: 2,
        code: 'P5R2',
        source: 'kiosk',
        status: 'waiting',
        waitingSince: demoAt('15:47'),
        plannedStart: null,
        isOwn: false,
        destination: null,
    },
    {
        // Másik orvos előjegyzése: a tervezett kezdés nem jön le.
        id: 3,
        code: 'H3N6',
        source: 'appointment',
        status: 'waiting',
        waitingSince: demoAt('15:28'),
        plannedStart: null,
        isOwn: false,
        destination: null,
    },
    {
        id: 4,
        code: 'N8T3',
        source: 'kiosk',
        status: 'called',
        waitingSince: demoAt('15:40'),
        plannedStart: null,
        isOwn: true,
        destination: '2. rendelő',
    },
    {
        id: 5,
        code: 'D6W9',
        source: 'kiosk',
        status: 'serving',
        waitingSince: demoAt('15:20'),
        plannedStart: null,
        isOwn: false,
        destination: '1. rendelő',
    },
    {
        // QR-ról kért jegy: a panasz csak a személyzetnek látszik (ADR-0001).
        id: 6,
        code: 'W6H3',
        source: 'qr',
        status: 'waiting',
        waitingSince: demoAt('15:58'),
        plannedStart: null,
        isOwn: false,
        destination: null,
        complaint: 'Reggel óta sántít a bal hátsó lábára.',
        species: 'dog',
    },
];

export const queueEmpty: QueueTicket[] = [];

function callEvent(
    sequence: number,
    ticketId: number,
    code: string,
    destination: string | null,
    calledAt: string,
    kind: CallEvent['kind'] = 'call',
): CallEvent {
    return {
        sequence,
        ticketId,
        code,
        destination,
        calledAt,
        expiresAt: demoAddMinutes(calledAt, 10),
        kind,
    };
}

/** A nap behívási eseményei (16:12-ig), sorszám szerint növekvő. */
export const callEvents: CallEvent[] = [
    callEvent(1, 5, 'D6W9', '1. rendelő', demoAt('16:03')),
    callEvent(2, 4, 'N8T3', '2. rendelő', demoAt('16:05')),
    callEvent(3, 2, 'P5R2', '1. rendelő', demoAt('16:08')),
    callEvent(4, 1, 'K7M4', '2. rendelő', demoAt('16:11')),
];

export const DEMO_DISPLAY_NOW = demoAt('16:12');

/** Aktív behívás (a választott vázlat kijelzője). */
export const displayActive: DisplayState = {
    current: callEvents[3],
    history: [callEvents[2], callEvents[1], callEvents[0]],
};

/** Nincs érvényes hívás: „Kérjük, figyelje a kijelzőt!” */
export const displayIdle: DisplayState = { current: null, history: [] };

/** Célállomás nélküli hívás. */
export const displayNoDestination: DisplayState = {
    current: callEvent(5, 3, 'H3N6', null, demoAt('16:13')),
    history: [callEvents[3], callEvents[2], callEvents[1]],
};

/**
 * ATVETEL 05: A, B, C, D, E tesztjegyek hívása, majd C ismétlése. A jegy-azonosító 101–105.
 * Elvárt: E után aktuális E, előzmény D, C, B; C ismétlése után aktuális C, előzmény E, D, B.
 */
export const atvetel05Codes = {
    A: 'C4H9',
    B: 'F7K3',
    C: 'M6X4',
    D: 'R9T4',
    E: 'W3N7',
} as const;

export const atvetel05Events: CallEvent[] = [
    callEvent(11, 101, atvetel05Codes.A, '1. rendelő', demoAt('10:00')),
    callEvent(12, 102, atvetel05Codes.B, '2. rendelő', demoAt('10:01')),
    callEvent(13, 103, atvetel05Codes.C, '1. rendelő', demoAt('10:02')),
    callEvent(14, 104, atvetel05Codes.D, '2. rendelő', demoAt('10:03')),
    callEvent(15, 105, atvetel05Codes.E, '1. rendelő', demoAt('10:04')),
    callEvent(
        16,
        103,
        atvetel05Codes.C,
        '1. rendelő',
        demoAt('10:05'),
        'repeat',
    ),
];

export const atvetel05Expected = {
    afterE: {
        current: atvetel05Codes.E,
        history: [atvetel05Codes.D, atvetel05Codes.C, atvetel05Codes.B],
    },
    afterRepeatC: {
        current: atvetel05Codes.C,
        history: [atvetel05Codes.E, atvetel05Codes.D, atvetel05Codes.B],
    },
} as const;

/** A sorszámkiadó állapotai. */
export const kioskStates: Record<KioskState['kind'], KioskState> = {
    ready: { kind: 'ready' },
    issuing: { kind: 'issuing' },
    issued: { kind: 'issued', code: 'J4P7', resetAfterSeconds: 30 },
    paused: {
        kind: 'paused',
        message: 'A kódkiadás most szünetel.',
    },
    // Csütörtök 10:00: a demó nyitvatartása (hétfőtől péntekig 10–20).
    closed: { kind: 'closed', nextOpeningAt: demoAt('10:00', '2027-01-14') },
    offline: { kind: 'offline' },
    unpaired: { kind: 'unpaired' },
};

/**
 * Az admin Eszközök előnézetének függő párosítókódja (a kijelzőé). Az előnézetben mindkét
 * tablet ezt fogadja el; élesben a kód egy eszközhöz kötött, és a szerver ellenőrzi.
 */
export const DEMO_PAIRING_CODE = '7KR4-M3XD';
