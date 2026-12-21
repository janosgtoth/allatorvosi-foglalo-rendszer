/**
 * DEMÓ – kitalált adatok, kizárólag az előnézethez. Munkatársi napi nézet.
 *
 * Pillanat: 2027. január 13., szerda 16:06 (DEMO_STAFF_NOW). dr. Minta Anna online sávja
 * 16:00–19:00, szünet 16:40–17:00, belső műtéti sáv 17:00–18:00, függő kérelem 18:00–18:20
 * (ATVETEL 03). A 16:00 és 16:30 foglalás a 03-as halmaz kínálatából került be.
 * dr. Próba Péter aznap rendel, de közzétett online sávja nincs. Függő kérelem még: január
 * 15-én kettő, 20-án egy (a sáv „jóváhagyásra vár” léptetőjéhez).
 */
import {
    demoAt,
    demoSlots,
    serviceBetegvizsgalat,
    serviceKaromvagas,
    serviceKismutet,
    serviceKontroll,
    serviceOltas,
    staffMinta,
    staffProba,
} from '@/demo/clinic';
import type { Appointment, SlotOption, StaffDay } from '@/types/foglalo';

export const DEMO_STAFF_NOW = demoAt('16:06');

/** Bodri: visszaigazolt kontroll, megérkezett (vár 6 perce). A gazdi visszaigazolásának alanya. */
export const appointmentBodri: Appointment = {
    id: 101,
    publicId: 'demo-01HZQ7K7M4BODRI',
    staffId: staffMinta.id,
    serviceId: serviceKontroll.id,
    serviceName: serviceKontroll.name,
    durationMin: 30,
    startsAt: demoAt('16:00'),
    endsAt: demoAt('16:30'),
    status: 'confirmed',
    source: 'online',
    approvalMode: 'auto',
    details: {
        ownerName: 'Minta Márta',
        petName: 'Bodri',
        returning: true,
        species: null,
        email: 'minta.marta@example.com',
        note: 'Kontroll a múlt heti kezelés után.',
    },
    ticket: { code: 'K7M4', status: 'waiting', arrivedAt: demoAt('16:00') },
};

/** Cirmi: visszaigazolt karomvágás, még nem érkezett meg (a jegy reserved). */
export const appointmentCirmi: Appointment = {
    id: 102,
    publicId: 'demo-01HZQ7T8R3CIRMI',
    staffId: staffMinta.id,
    serviceId: serviceKaromvagas.id,
    serviceName: serviceKaromvagas.name,
    durationMin: 10,
    startsAt: demoAt('16:30'),
    endsAt: demoAt('16:40'),
    status: 'confirmed',
    source: 'online',
    approvalMode: 'auto',
    details: {
        ownerName: 'Teszt Elek',
        petName: 'Cirmi',
        returning: false,
        species: 'cat',
        // Elgépelt cím: a visszaigazolás nem ment ki (admin levélhibák).
        email: 'teszt.elek@example.invalid',
        note: null,
    },
    ticket: { code: 'T8R3', status: 'reserved', arrivedAt: null },
};

/** Mogyoró: függő kérelem 18:00–18:20 (kézi jóváhagyás, még nincs kód). */
export const appointmentMogyoro: Appointment = {
    id: 103,
    publicId: 'demo-01HZQ7MOGYORO',
    staffId: staffMinta.id,
    serviceId: serviceBetegvizsgalat.id,
    serviceName: serviceBetegvizsgalat.name,
    durationMin: 20,
    startsAt: demoAt('18:00'),
    endsAt: demoAt('18:20'),
    status: 'pending',
    source: 'online',
    approvalMode: 'manual',
    details: {
        ownerName: 'Próba Panna',
        petName: 'Mogyoró',
        returning: false,
        species: 'small_rodent',
        email: 'proba.panna@example.com',
        note: 'Két napja keveset eszik.',
    },
    ticket: null,
};

/** dr. Próba Péter személyzet által rögzített vizitje; megérkezett 15:28-kor. */
export const appointmentPotty: Appointment = {
    id: 201,
    publicId: 'demo-01HZQ7H3N6POTTY',
    staffId: staffProba.id,
    serviceId: serviceOltas.id,
    serviceName: serviceOltas.name,
    durationMin: 10,
    startsAt: demoAt('15:30'),
    endsAt: demoAt('15:40'),
    status: 'confirmed',
    source: 'staff',
    approvalMode: 'auto',
    details: {
        ownerName: 'Demó Dóra',
        petName: 'Pötty',
        returning: true,
        species: null,
        email: 'demo.dora@example.com',
        note: null,
    },
    ticket: { code: 'H3N6', status: 'waiting', arrivedAt: demoAt('15:28') },
};

export const appointmentBolyhos: Appointment = {
    id: 202,
    publicId: 'demo-01HZQ7R4K8BOLYHOS',
    staffId: staffProba.id,
    serviceId: serviceBetegvizsgalat.id,
    serviceName: serviceBetegvizsgalat.name,
    durationMin: 20,
    startsAt: demoAt('16:20'),
    endsAt: demoAt('16:40'),
    status: 'confirmed',
    source: 'staff',
    approvalMode: 'manual',
    details: {
        ownerName: 'Kitalált Károly',
        petName: 'Bolyhos',
        returning: false,
        species: 'rabbit',
        email: 'kitalalt.karoly@example.com',
        note: 'Tüsszög.',
    },
    ticket: { code: 'R4K8', status: 'reserved', arrivedAt: null },
};

/** dr. Minta Anna napja (saját nézet: minden részlet látszik). */
export const staffDayMinta: StaffDay = {
    date: '2027-01-13',
    staff: staffMinta,
    shift: { startsAt: demoAt('16:00'), endsAt: demoAt('19:00') },
    rows: [
        { kind: 'appointment', appointment: appointmentBodri },
        { kind: 'appointment', appointment: appointmentCirmi },
        { kind: 'break', startsAt: demoAt('16:40'), endsAt: demoAt('17:00') },
        {
            kind: 'internal_window',
            startsAt: demoAt('17:00'),
            endsAt: demoAt('18:00'),
            label: serviceKismutet.name,
            free: true,
        },
        { kind: 'appointment', appointment: appointmentMogyoro },
        { kind: 'free', startsAt: demoAt('18:20'), endsAt: demoAt('19:00') },
    ],
};

/** dr. Próba Péter napja (az admin össznézetéhez; a munkatárs ezt nem látja). */
export const staffDayProba: StaffDay = {
    date: '2027-01-13',
    staff: staffProba,
    shift: { startsAt: demoAt('15:00'), endsAt: demoAt('18:00') },
    rows: [
        { kind: 'free', startsAt: demoAt('15:00'), endsAt: demoAt('15:30') },
        { kind: 'appointment', appointment: appointmentPotty },
        { kind: 'free', startsAt: demoAt('15:40'), endsAt: demoAt('16:20') },
        { kind: 'appointment', appointment: appointmentBolyhos },
        { kind: 'free', startsAt: demoAt('16:40'), endsAt: demoAt('18:00') },
    ],
};

/** Üres nap: dr. Minta Anna csütörtökön nem rendel. */
export const staffDayEmpty: StaffDay = {
    date: '2027-01-14',
    staff: staffMinta,
    shift: null,
    rows: [],
};

/**
 * Kézi foglalás szabad kezdései 16:06-kor dr. Minta Anna naptárában (szolgáltatás-azonosító
 * szerint). A belső sávba csak a Kisműtét foglalható, oda pontosan egy kezdés van (17:00).
 */
export const staffBookingOptions: Record<number, SlotOption[]> = {
    [serviceOltas.id]: demoSlots(1, 10, ['18:20', '18:30', '18:40', '18:50']),
    [serviceKaromvagas.id]: demoSlots(1, 10, [
        '18:20',
        '18:30',
        '18:40',
        '18:50',
    ]),
    [serviceBetegvizsgalat.id]: demoSlots(1, 20, ['18:20', '18:30', '18:40']),
    [serviceKontroll.id]: demoSlots(1, 30, ['18:20', '18:30']),
    [serviceKismutet.id]: demoSlots(1, 60, ['17:00']),
};

// ------------------------------------------------------------ Későbbi napok függő kérelemmel

/** Függő kérelem dr. Minta Anna egy későbbi napján (kézi jóváhagyású betegvizsgálat). */
function pendingRequest(
    id: number,
    date: string,
    start: string,
    end: string,
    details: Appointment['details'],
): Appointment {
    return {
        id,
        publicId: `demo-fuggo-${id}`,
        staffId: staffMinta.id,
        serviceId: serviceBetegvizsgalat.id,
        serviceName: serviceBetegvizsgalat.name,
        durationMin: 20,
        startsAt: demoAt(start, date),
        endsAt: demoAt(end, date),
        status: 'pending',
        source: 'online',
        approvalMode: 'manual',
        details,
        ticket: null,
    };
}

/** Péntek: két függő kérelem. */
export const staffDayMintaFriday: StaffDay = {
    date: '2027-01-15',
    staff: staffMinta,
    shift: {
        startsAt: demoAt('16:00', '2027-01-15'),
        endsAt: demoAt('19:00', '2027-01-15'),
    },
    rows: [
        {
            kind: 'free',
            startsAt: demoAt('16:00', '2027-01-15'),
            endsAt: demoAt('17:00', '2027-01-15'),
        },
        {
            kind: 'appointment',
            appointment: pendingRequest(104, '2027-01-15', '17:00', '17:20', {
                ownerName: 'Kitalált Kata',
                petName: 'Morzsi',
                returning: true,
                species: null,
                email: 'kitalalt.kata@example.com',
                note: 'Vakarja a fülét.',
            }),
        },
        {
            kind: 'free',
            startsAt: demoAt('17:20', '2027-01-15'),
            endsAt: demoAt('18:10', '2027-01-15'),
        },
        {
            kind: 'appointment',
            appointment: pendingRequest(105, '2027-01-15', '18:10', '18:30', {
                ownerName: 'Demó Dénes',
                petName: 'Pamacs',
                returning: false,
                species: 'cat',
                email: 'demo.denes@example.com',
                note: 'Hányt reggel.',
            }),
        },
        {
            kind: 'free',
            startsAt: demoAt('18:30', '2027-01-15'),
            endsAt: demoAt('19:00', '2027-01-15'),
        },
    ],
};

/** A következő szerda: egy függő kérelem. */
export const staffDayMintaNextWednesday: StaffDay = {
    date: '2027-01-20',
    staff: staffMinta,
    shift: {
        startsAt: demoAt('16:00', '2027-01-20'),
        endsAt: demoAt('19:00', '2027-01-20'),
    },
    rows: [
        {
            kind: 'free',
            startsAt: demoAt('16:00', '2027-01-20'),
            endsAt: demoAt('17:40', '2027-01-20'),
        },
        {
            kind: 'appointment',
            appointment: pendingRequest(106, '2027-01-20', '17:40', '18:00', {
                ownerName: 'Próba Pál',
                petName: 'Bogyó',
                returning: true,
                species: null,
                email: 'proba.pal@example.com',
                note: null,
            }),
        },
        {
            kind: 'free',
            startsAt: demoAt('18:00', '2027-01-20'),
            endsAt: demoAt('19:00', '2027-01-20'),
        },
    ],
};

/** dr. Minta Anna későbbi napjai a függő kérelmek léptetéséhez (a vizsgált nap után). */
export const staffDaysMintaLater: StaffDay[] = [
    staffDayMintaFriday,
    staffDayMintaNextWednesday,
];
