/**
 * DEMÓ – csak az előnézethez (/elonezet/gazdi). A @/demo fixture-jeiből (ATVETEL 03, 2027.
 * január 13.) állítja elő a gazdi oldalak propsait, a hivatkozások az előnézeti útvonalakra
 * mutatnak, így a három keresési út végigkattintható. Élesben ugyanezt a szerver számolja.
 */
import {
    DEMO_DATE,
    clinic,
    serviceTree,
    staff,
    staffMinta,
} from '@/demo/clinic';
import {
    arrivalStates,
    availabilityByService,
    bookingDetailsNew,
    bookingDetailsReturning,
    earliestBetegvizsgalat,
    earliestOltasTie,
    resultConfirmed,
    resultPending,
} from '@/demo/gazdi';
import { formatDuration } from '@/lib/format';
import type {
    BookingDetails,
    IsoDate,
    Service,
    ServiceCategory,
    ServiceNode,
    SlotOption,
} from '@/types/foglalo';
import type { ArrivalProps } from './Arrival';
import type { ChooseProps } from './Choose';
import type { ChooseSlotProps } from './ChooseSlot';
import type { DetailsProps } from './Details';
import type { EarliestProps } from './Earliest';
import type { HomeProps } from './Home';
import type { ResultProps } from './Result';
import type { SummaryProps } from './Summary';
import type {
    ChoiceGroup,
    ChoiceOption,
    DetailsForm,
    LinkedSlot,
    SelectionLine,
} from './types';

type Query = Record<string, string | number>;

export function url(slug = '', query: Query = {}): string {
    const search = new URLSearchParams(
        Object.entries(query).map(([key, value]) => [key, String(value)]),
    ).toString();

    return `/elonezet/gazdi${slug ? `/${slug}` : ''}${search ? `?${search}` : ''}`;
}

// ------------------------------------------------------------ Katalógus

/** Nyilvános: aktív, nem belső, van jogosult munkatárs; kategóriánál van ilyen leszármazott. */
function isPublic(node: ServiceNode): boolean {
    return node.kind === 'service'
        ? node.active &&
              node.visibility === 'public' &&
              node.staffIds.length > 0
        : node.active && node.children.some(isPublic);
}

function publicServices(nodes: ServiceNode[]): Service[] {
    return nodes
        .filter(isPublic)
        .flatMap((node) =>
            node.kind === 'service' ? [node] : publicServices(node.children),
        );
}

/** A kategóriák útja a gyökértől a keresett elemig (az elemet nem tartalmazza, ha szolgáltatás). */
function pathTo(
    id: number,
    kind: ServiceNode['kind'],
    nodes: ServiceNode[] = serviceTree,
    trail: ServiceCategory[] = [],
): ServiceCategory[] | null {
    for (const node of nodes) {
        if (node.id === id && node.kind === kind) {
            return node.kind === 'category' ? [...trail, node] : trail;
        }

        if (node.kind === 'category') {
            const found = pathTo(id, kind, node.children, [...trail, node]);

            if (found) {
                return found;
            }
        }
    }

    return null;
}

const allServices = publicServices(serviceTree);

function service(id: number): Service {
    return allServices.find((item) => item.id === id) ?? allServices[0];
}

function staffName(id: number): string {
    return staff.find((member) => member.id === id)?.displayName ?? '';
}

function visitLine(item: Service): SelectionLine {
    return {
        label: 'Vizit',
        value: `${item.name} · ${formatDuration(item.durationMin)}`,
    };
}

function serviceOption(item: Service, href: string): ChoiceOption {
    return {
        kind: 'service',
        id: item.id,
        name: item.name,
        durationMin: item.durationMin,
        approvalMode: item.approvalMode,
        href,
    };
}

/** Felső kategóriánként csoportosított nyilvános vizitek (munkatárs és „Legkorábbi” út). */
function groupedServices(
    href: (item: Service) => string,
    filter: (item: Service) => boolean = () => true,
): ChoiceGroup[] {
    return serviceTree
        .filter(isPublic)
        .map((node) => ({
            heading: node.name,
            options: publicServices([node])
                .filter(filter)
                .map((item) => serviceOption(item, href(item))),
        }))
        .filter((group) => group.options.length > 0);
}

// ------------------------------------------------------------ Kezdőoldal és választás

export function home(): HomeProps {
    return {
        clinic,
        entries: {
            byService: url('tipus'),
            byStaff: url('munkatars'),
            earliest: url('legkorabbi'),
        },
        openingHours: [
            { days: 'Hétfő–péntek', hours: '10–20' },
            { days: 'Szombat', hours: '10–12' },
            { days: 'Vasárnap', hours: '18–20' },
        ],
        openingExceptions: [{ days: 'December 24–26.', hours: 'zárva' }],
        // Az előnézet ne töltsön külső tartalmat.
        facebookEmbedUrl: null,
    };
}

export function byService(categoryId: number | null): ChooseProps {
    const path = categoryId ? (pathTo(categoryId, 'category') ?? []) : [];
    const nodes = path.at(-1)?.children ?? serviceTree;
    const parent = path.at(-2);

    return {
        picks: path.length
            ? [
                  {
                      label: 'Kategória',
                      value: path.map((node) => node.name).join(' › '),
                  },
              ]
            : [],
        groups: [
            {
                heading: null,
                options: nodes.filter(isPublic).map((node) =>
                    node.kind === 'category'
                        ? {
                              kind: 'category',
                              id: node.id,
                              name: node.name,
                              serviceNames: publicServices(node.children).map(
                                  (item) => item.name,
                              ),
                              href: url('tipus', { kategoria: node.id }),
                          }
                        : serviceOption(
                              node,
                              url('tipus-munkatars', { szolgaltatas: node.id }),
                          ),
                ),
            },
        ],
        backHref: path.length
            ? url('tipus', parent ? { kategoria: parent.id } : {})
            : url(),
    };
}

export function byServiceStaff(serviceId: number): ChooseProps {
    const item = service(serviceId);
    const parent = pathTo(item.id, 'service')?.at(-1);

    return {
        picks: [visitLine(item)],
        groups: [
            {
                heading: null,
                options: [
                    ...staff
                        .filter((member) => item.staffIds.includes(member.id))
                        .map((member): ChoiceOption => ({
                            kind: 'staff',
                            id: member.id,
                            name: member.displayName,
                            serviceNames: [],
                            href: url('idopont', {
                                szolgaltatas: item.id,
                                munkatars: member.id,
                            }),
                        })),
                    {
                        kind: 'anyone',
                        href: url('idopont', {
                            szolgaltatas: item.id,
                            munkatars: 'barki',
                        }),
                    },
                ],
            },
        ],
        backHref: url('tipus', parent ? { kategoria: parent.id } : {}),
    };
}

export function byStaff(): ChooseProps {
    return {
        picks: [],
        groups: [
            {
                heading: null,
                options: staff
                    .map((member): ChoiceOption => ({
                        kind: 'staff',
                        id: member.id,
                        name: member.displayName,
                        serviceNames: allServices
                            .filter((item) => item.staffIds.includes(member.id))
                            .map((item) => item.name),
                        href: url('munkatars-szolgaltatas', {
                            munkatars: member.id,
                        }),
                    }))
                    .filter(
                        (option) =>
                            option.kind === 'staff' &&
                            option.serviceNames.length > 0,
                    ),
            },
        ],
        backHref: url(),
    };
}

export function byStaffServices(staffId: number): ChooseProps {
    return {
        picks: [{ label: 'Munkatárs', value: staffName(staffId) }],
        groups: groupedServices(
            (item) =>
                url('idopont', { szolgaltatas: item.id, munkatars: staffId }),
            (item) => item.staffIds.includes(staffId),
        ),
        backHref: url('munkatars'),
    };
}

// ------------------------------------------------------------ Legkorábbi időpont

export function earliestServices(): ChooseProps {
    return {
        picks: [],
        groups: groupedServices((item) =>
            url('legkorabbi-talalat', { szolgaltatas: item.id }),
        ),
        backHref: url(),
        earliest: true,
    };
}

function toDetails(slot: SlotOption, serviceId: number): LinkedSlot {
    return {
        ...slot,
        href: url('adatok', {
            szolgaltatas: serviceId,
            munkatars: slot.staffId,
            kezdes: slot.startsAt,
        }),
    };
}

export function earliest(serviceId: number): EarliestProps {
    const item = service(serviceId);
    const fixtures: Record<number, SlotOption[]> = {
        21: earliestBetegvizsgalat,
        11: earliestOltasTie,
    };
    // Egyébként: munkatársanként az első kezdés a január 13-i kínálatból.
    const options =
        fixtures[item.id] ??
        staff.flatMap((member) =>
            (availabilityByService[item.id]?.slots ?? [])
                .filter((slot) => slot.staffId === member.id)
                .slice(0, 1),
        );

    return {
        picks: [visitLine(item)],
        options: options.map((slot) => toDetails(slot, item.id)),
        staff,
        allSlotsHref: url('idopont', {
            szolgaltatas: item.id,
            munkatars: 'barki',
        }),
        backHref: url('legkorabbi'),
    };
}

// ------------------------------------------------------------ Időpontválasztás

const TODAY: IsoDate = '2027-01-11';
const HORIZON_DAYS = 30;
/** A demóban két napon van szabad sáv (dr. Minta Anna): január 13. és 18. */
const OPEN_DAYS: IsoDate[] = [DEMO_DATE, '2027-01-18'];

function shiftDate(date: IsoDate, days: number): IsoDate {
    const value = new Date(`${date}T12:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

function daySlots(
    serviceId: number,
    staffId: number | null,
    date: IsoDate,
): SlotOption[] {
    if (!OPEN_DAYS.includes(date)) {
        return [];
    }

    // A fixture január 13-i; téli dátumoknál a nap cseréje helyes időt ad.
    return (availabilityByService[serviceId]?.slots ?? [])
        .filter((slot) => staffId === null || slot.staffId === staffId)
        .map((slot) => ({
            ...slot,
            startsAt: slot.startsAt.replace(DEMO_DATE, date),
            endsAt: slot.endsAt.replace(DEMO_DATE, date),
        }));
}

export function slots(
    serviceId: number,
    staffParam: string,
    date: IsoDate,
): ChooseSlotProps {
    const item = service(serviceId);
    const staffId = staffParam === 'barki' ? null : Number(staffParam);
    const daySlotsFor = (day: IsoDate) => daySlots(item.id, staffId, day);
    const last = shiftDate(TODAY, HORIZON_DAYS);
    const next = OPEN_DAYS.find(
        (day) => day > date && daySlotsFor(day).length > 0,
    );
    const dayUrl = (day: IsoDate) =>
        url('idopont', {
            szolgaltatas: item.id,
            munkatars: staffParam,
            nap: day,
        });

    return {
        picks: [
            visitLine(item),
            {
                label: 'Munkatárs',
                value: staffId === null ? 'Bárki' : staffName(staffId),
            },
        ],
        date,
        slots: daySlotsFor(date).map((slot) => toDetails(slot, item.id)),
        staff,
        nextAvailable: next ? { date: next, href: dayUrl(next) } : null,
        prevDayHref: date > TODAY ? dayUrl(shiftDate(date, -1)) : null,
        nextDayHref: date < last ? dayUrl(shiftDate(date, 1)) : null,
        backHref: url('tipus-munkatars', { szolgaltatas: item.id }),
    };
}

/**
 * Ütközés: a 16:00–16:30-at közben más foglalta le, a friss lista már nélküle (és 16:10 nélkül).
 * A `message` a 03 SlotUnavailable szövege, ahogy a szerver a `conflict` flash-ben adja.
 */
export function conflict(
    message = 'Ezt az időpontot közben lefoglalták. Kérjük, válasszon másikat!',
): ChooseSlotProps {
    const base = slots(31, String(staffMinta.id), DEMO_DATE);

    return {
        ...base,
        slots: base.slots
            .filter((slot) => slot.startsAt > `${DEMO_DATE}T16:30`)
            .map((slot) => ({
                ...slot,
                href: url('osszesites-automatikus', {
                    szolgaltatas: 31,
                    munkatars: slot.staffId,
                    kezdes: slot.startsAt,
                }),
            })),
        conflict: message,
        retainedDetails: bookingDetailsReturning,
    };
}

// ------------------------------------------------------------ Adatlap és összesítés

function slotFromQuery(query: URLSearchParams, fallbackService: number) {
    const item = service(Number(query.get('szolgaltatas') ?? fallbackService));
    const staffId = Number(query.get('munkatars') ?? staffMinta.id);
    const startsAt =
        query.get('kezdes') ??
        (item.approvalMode === 'manual'
            ? `${DEMO_DATE}T18:00:00+01:00`
            : `${DEMO_DATE}T16:00:00+01:00`);
    const endsAt = new Date(
        new Date(startsAt).getTime() + item.durationMin * 60_000,
    ).toISOString();

    return { item, staffId, startsAt, endsAt };
}

function slotQuery(slot: ReturnType<typeof slotFromQuery>): Query {
    return {
        szolgaltatas: slot.item.id,
        munkatars: slot.staffId,
        kezdes: slot.startsAt,
    };
}

function demoDetails(manual: boolean): BookingDetails {
    return manual ? bookingDetailsNew : bookingDetailsReturning;
}

function toForm(details: BookingDetails): DetailsForm {
    return {
        ...details,
        ownerName: details.ownerName ?? '',
        petName: details.petName ?? '',
        email: details.email ?? '',
        note: details.note ?? '',
    };
}

export function details(
    query: URLSearchParams,
    variant: 'blank' | 'new' | 'errors',
): DetailsProps {
    const slot = slotFromQuery(query, 31);
    const prefilled = query.get('kitoltve') === 'igen';

    return {
        picks: [
            visitLine(slot.item),
            {
                label: 'Időpont',
                startsAt: slot.startsAt,
                endsAt: slot.endsAt,
            },
            { label: 'Munkatárs', value: staffName(slot.staffId) },
        ],
        details:
            variant === 'new'
                ? toForm(bookingDetailsNew)
                : variant === 'errors'
                  ? {
                        ownerName: '',
                        petName: 'Mogyoró',
                        returning: false,
                        species: null,
                        email: 'proba.panna@',
                        note: '',
                    }
                  : prefilled
                    ? toForm(demoDetails(slot.item.approvalMode === 'manual'))
                    : null,
        errors:
            variant === 'errors'
                ? {
                      ownerName: 'Kérjük, adja meg a nevét.',
                      species: 'Új állatnál kérjük, válassza ki az állatfajt.',
                      email: 'Kérjük, érvényes e-mail-címet adjon meg, például nev@example.com.',
                  }
                : {},
        submitUrl: url('adatok', slotQuery(slot)),
        backHref: url('idopont', {
            szolgaltatas: slot.item.id,
            munkatars: slot.staffId,
        }),
    };
}

export function summary(
    query: URLSearchParams,
    fallbackService: number,
): SummaryProps {
    const slot = slotFromQuery(query, fallbackService);
    const manual = slot.item.approvalMode === 'manual';

    return {
        visit: {
            serviceName: slot.item.name,
            durationMin: slot.item.durationMin,
            approvalMode: slot.item.approvalMode,
            staffName: staffName(slot.staffId),
            startsAt: slot.startsAt,
            endsAt: slot.endsAt,
        },
        details: demoDetails(manual),
        submitUrl: url('osszesites', {
            eredmeny: manual ? 'kerelem' : 'visszaigazolva',
        }),
        submissionKey: 'demo-0001',
        editSlotHref: url('idopont', {
            szolgaltatas: slot.item.id,
            munkatars: slot.staffId,
        }),
        editDetailsHref: url('adatok', {
            ...slotQuery(slot),
            kitoltve: 'igen',
        }),
        backHref: url('adatok', { ...slotQuery(slot), kitoltve: 'igen' }),
    };
}

// ------------------------------------------------------------ Eredmény és érkezés

export function result(kind: 'pending' | 'confirmed'): ResultProps {
    return {
        appointment: kind === 'pending' ? resultPending : resultConfirmed,
        staff: staffMinta,
        clinic,
        homeHref: url(),
    };
}

export function arrival(
    kind: keyof typeof arrivalStates,
    justArrived = false,
): ArrivalProps {
    return {
        state: arrivalStates[kind],
        staff: kind === 'invalid' || kind === 'expired' ? null : staffMinta,
        clinic,
        submitUrl: url('erkezes'),
        justArrived,
    };
}
