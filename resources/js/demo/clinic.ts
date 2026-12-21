/**
 * DEMÓ – kitalált adatok, kizárólag az előnézethez (/elonezet, csak helyi környezet).
 * Nincs bennük valódi munkatárs, gazdi, e-mail vagy beosztás. Az e-mailek a foglalt
 * example.com tartományba mutatnak. A rendelő neve, címe és telefonszáma a nyilvános
 * adat (KOVETELMENYEK 1.), az admin később szerkesztheti.
 *
 * Forgatókönyv: az ATVETEL 03 napja, 2027. január 13., szerda (téli idő, UTC+1).
 */
import type {
    ClinicInfo,
    IsoDate,
    IsoDateTime,
    Service,
    ServiceCategory,
    SlotOption,
    StaffMember,
} from '@/types/foglalo';

export const DEMO_NOTICE = 'Demóadat: kitalált nevek, kódok és időpontok.';

/** A vizsgált nap. */
export const DEMO_DATE: IsoDate = '2027-01-13';

/** Helyi idő → ISO, pl. demoAt('16:00') = "2027-01-13T16:00:00+01:00". Csak téli dátumokra. */
export function demoAt(time: string, date: IsoDate = DEMO_DATE): IsoDateTime {
    return `${date}T${time}:00+01:00`;
}

/** Percek hozzáadása egy demóidőponthoz (UTC+1 téli idő). */
export function demoAddMinutes(
    value: IsoDateTime,
    minutes: number,
): IsoDateTime {
    const shifted = new Date(new Date(value).getTime() + minutes * 60_000);
    const local = new Date(shifted.getTime() + 60 * 60_000).toISOString();

    return `${local.slice(0, 19)}+01:00`;
}

export const clinic: ClinicInfo = {
    name: 'Minta Állatorvosi Rendelő',
    shortName: 'Minta Rendelő',
    address: '1234 Budapest, Minta utca 1.',
    phone: '+36 1 234 5678',
};

export const staffMinta: StaffMember = { id: 1, displayName: 'dr. Minta Anna' };
export const staffProba: StaffMember = {
    id: 2,
    displayName: 'dr. Próba Péter',
};
export const staff: StaffMember[] = [staffMinta, staffProba];

// ------------------------------------------------------------ Szolgáltatások

export const serviceOltas: Service = {
    kind: 'service',
    id: 11,
    name: 'Oltás',
    durationMin: 10,
    visibility: 'public',
    approvalMode: 'auto',
    staffIds: [1, 2],
    active: true,
};

export const serviceKaromvagas: Service = {
    kind: 'service',
    id: 12,
    name: 'Karomvágás',
    durationMin: 10,
    visibility: 'public',
    approvalMode: 'auto',
    staffIds: [1, 2],
    active: true,
};

/** Kézi jóváhagyású: a gazdi gombja „Kérelem elküldése”. */
export const serviceBetegvizsgalat: Service = {
    kind: 'service',
    id: 21,
    name: 'Betegvizsgálat',
    durationMin: 20,
    visibility: 'public',
    approvalMode: 'manual',
    staffIds: [1, 2],
    active: true,
};

/** Automatikus: a gazdi gombja „Időpont foglalása”. Csak dr. Minta Anna végezheti. */
export const serviceKontroll: Service = {
    kind: 'service',
    id: 31,
    name: 'Kontroll',
    durationMin: 30,
    visibility: 'public',
    approvalMode: 'auto',
    staffIds: [1],
    active: true,
};

/** Kizárólag belső: csak a belső műtéti sávba foglalható, a gazdi nem látja. */
export const serviceKismutet: Service = {
    kind: 'service',
    id: 41,
    name: 'Kisműtét',
    durationMin: 60,
    visibility: 'internal',
    approvalMode: 'auto',
    staffIds: [1],
    active: true,
};

/** Archivált (inaktív) elem a háromszintű ág bemutatására; a gazdi nem láthatja. */
export const serviceBorvizsgalat: Service = {
    kind: 'service',
    id: 22,
    name: 'Bőrgyógyászati vizsgálat',
    durationMin: 20,
    visibility: 'public',
    approvalMode: 'manual',
    staffIds: [2],
    active: false,
};

export const services: Service[] = [
    serviceOltas,
    serviceKaromvagas,
    serviceBetegvizsgalat,
    serviceBorvizsgalat,
    serviceKontroll,
    serviceKismutet,
];

/** Kategória › (almenü ›) szolgáltatás. Az inaktív (archivált) ágat a gazdi felület kiszűri. */
export const serviceTree: ServiceCategory[] = [
    {
        kind: 'category',
        id: 1,
        name: 'Rövid beavatkozások',
        active: true,
        children: [serviceOltas, serviceKaromvagas],
    },
    {
        kind: 'category',
        id: 2,
        name: 'Vizsgálatok',
        active: true,
        children: [
            serviceBetegvizsgalat,
            {
                // Aktív almenü: a kategória › almenü › szolgáltatás ág élőben is látszik.
                kind: 'category',
                id: 3,
                name: 'Kontrollok',
                active: true,
                children: [serviceKontroll],
            },
            {
                kind: 'category',
                id: 5,
                name: 'Szakvizsgálatok',
                active: false,
                children: [serviceBorvizsgalat],
            },
        ],
    },
    {
        kind: 'category',
        id: 4,
        name: 'Beavatkozások',
        active: true,
        children: [serviceKismutet],
    },
];

/** Kezdések listájából időpont-opciók (a vég a vizit hossza szerint). */
export function demoSlots(
    staffId: number,
    durationMin: number,
    starts: string[],
    date: IsoDate = DEMO_DATE,
): SlotOption[] {
    return starts.map((time) => {
        const startsAt = demoAt(time, date);

        return {
            startsAt,
            endsAt: demoAddMinutes(startsAt, durationMin),
            staffId,
            durationMin,
        };
    });
}
