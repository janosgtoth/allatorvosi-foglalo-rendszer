/**
 * DEMÓ – kitalált adatok, kizárólag az előnézethez. Gazdi foglalás és érkezés.
 *
 * Pillanat: 2027. január 11., hétfő 10:00 (ATVETEL 03 tesztóra); a vizsgált nap január 13.
 * A kínálat dr. Minta Anna közzétett sávjából pontosan az ATVETEL 03 halmazai.
 */
import {
    demoAt,
    demoSlots,
    serviceBetegvizsgalat,
    serviceKaromvagas,
    serviceKismutet,
    serviceKontroll,
    serviceOltas,
} from '@/demo/clinic';
import { appointmentBodri, appointmentMogyoro } from '@/demo/naptar';
import type {
    Appointment,
    ArrivalState,
    BookingDetails,
    DayAvailability,
    SlotOption,
} from '@/types/foglalo';

export const DEMO_GUEST_NOW = demoAt('10:00', '2027-01-11');

/** Január 13. kínálata szolgáltatás-azonosító szerint (ATVETEL 03 táblázat). */
export const availabilityByService: Record<number, DayAvailability> = {
    [serviceOltas.id]: {
        date: '2027-01-13',
        serviceId: serviceOltas.id,
        slots: demoSlots(1, 10, [
            '16:00',
            '16:10',
            '16:20',
            '16:30',
            '18:20',
            '18:30',
            '18:40',
            '18:50',
        ]),
        nextAvailableDate: null,
    },
    [serviceKaromvagas.id]: {
        date: '2027-01-13',
        serviceId: serviceKaromvagas.id,
        slots: demoSlots(1, 10, [
            '16:00',
            '16:10',
            '16:20',
            '16:30',
            '18:20',
            '18:30',
            '18:40',
            '18:50',
        ]),
        nextAvailableDate: null,
    },
    [serviceBetegvizsgalat.id]: {
        date: '2027-01-13',
        serviceId: serviceBetegvizsgalat.id,
        slots: demoSlots(1, 20, [
            '16:00',
            '16:10',
            '16:20',
            '18:20',
            '18:30',
            '18:40',
        ]),
        nextAvailableDate: null,
    },
    [serviceKontroll.id]: {
        date: '2027-01-13',
        serviceId: serviceKontroll.id,
        slots: demoSlots(1, 30, ['16:00', '16:10', '18:20', '18:30']),
        nextAvailableDate: null,
    },
    /** A belső műtét a gazdinak: nincs találat. */
    [serviceKismutet.id]: {
        date: '2027-01-13',
        serviceId: serviceKismutet.id,
        slots: [],
        nextAvailableDate: null,
    },
};

/** Üres nap: szombat, a következő szabad nap hétfő. */
export const availabilityEmptyDay: DayAvailability = {
    date: '2027-01-16',
    serviceId: serviceKontroll.id,
    slots: [],
    nextAvailableDate: '2027-01-18',
};

/**
 * „Legkorábbi időpont”, ATVETEL 03 változat: dr. Próba Péternek 15:50-es közzétett sávja van,
 * így a Betegvizsgálat globális első találata 15:50 (kezdés, majd munkatárs szerint rendezve).
 */
export const earliestBetegvizsgalat: SlotOption[] = [
    ...demoSlots(2, 20, ['15:50']),
    ...demoSlots(1, 20, ['16:00']),
];

/** Holtverseny: mindkét munkatárs első oltási kezdése 16:00, a gazdi választ. */
export const earliestOltasTie: SlotOption[] = [
    ...demoSlots(1, 10, ['16:00']),
    ...demoSlots(2, 10, ['16:00']),
];

/** Visszatérő gazdi adatlapja (faj nem kötelező). */
export const bookingDetailsReturning: BookingDetails = {
    ownerName: 'Minta Márta',
    petName: 'Bodri',
    returning: true,
    species: null,
    email: 'minta.marta@example.com',
    note: null,
};

/** Új állat adatlapja (a faj kötelező). */
export const bookingDetailsNew: BookingDetails = {
    ownerName: 'Próba Panna',
    petName: 'Mogyoró',
    returning: false,
    species: 'small_rodent',
    email: 'proba.panna@example.com',
    note: 'Két napja keveset eszik.',
};

/** Bodri foglalása érkezés előtt: a kód kész, a jegy még nem került a várólistára. */
export const appointmentBodriBeforeArrival: Appointment = {
    ...appointmentBodri,
    ticket: { code: 'K7M4', status: 'reserved', arrivedAt: null },
};

/** Eredmény: automatikus visszaigazolás (kóddal) és kézi kérelem (kód nélkül). */
export const resultConfirmed = appointmentBodriBeforeArrival;
export const resultPending = appointmentMogyoro;

/** Az e-mailes „Megérkeztem” oldal állapotai (Bodri, 16:00–16:30; jelezhető 15:50-től). */
export const arrivalStates: Record<ArrivalState['kind'], ArrivalState> = {
    ready: { kind: 'ready', appointment: appointmentBodriBeforeArrival },
    too_early: {
        kind: 'too_early',
        appointment: appointmentBodriBeforeArrival,
        opensAt: demoAt('15:50'),
    },
    arrived: {
        kind: 'arrived',
        appointment: appointmentBodri,
        arrivedAt: demoAt('16:00'),
    },
    expired: { kind: 'expired' },
    invalid: { kind: 'invalid' },
};
