/**
 * Közös prop-típusok az öt felülethez (Gazdi, Naptar, Admin, Sorszam, Kijelzo).
 *
 * A mezők a docs/MUSZAKI-TERV.md adatmodelljét követik camelCase alakban. A szerver
 * később ugyanezt a formát adja az Inertia-propsokban, az előnézet a resources/js/demo/
 * kitalált adataival tölti fel. Időpontok: ISO 8601 időeltolással (Europe/Budapest).
 */

/** ISO 8601 időpont időeltolással, pl. "2027-01-13T16:00:00+01:00". */
export type IsoDateTime = string;
/** Helyi naptári nap, pl. "2027-01-13". */
export type IsoDate = string;

// ---------------------------------------------------------------- Rendelő

export type ClinicInfo = {
    name: string;
    shortName: string;
    address: string;
    phone: string;
};

export type StaffMember = {
    id: number;
    displayName: string;
};

// ---------------------------------------------------------------- Katalógus

export type ServiceVisibility = 'public' | 'internal';
export type ApprovalMode = 'manual' | 'auto';

export type Service = {
    kind: 'service';
    id: number;
    name: string;
    durationMin: number;
    visibility: ServiceVisibility;
    approvalMode: ApprovalMode;
    /** Jogosult munkatársak (pozitív engedélyező lista). */
    staffIds: number[];
    active: boolean;
    description?: string | null;
    /** A közvetlen kategória; a napi nézet foglalási kínálatában (09: kategória, majd vizittípus). */
    category?: { id: number; name: string };
};

export type ServiceCategory = {
    kind: 'category';
    id: number;
    name: string;
    active: boolean;
    /** Sorrendben: almenük és szolgáltatások. */
    children: ServiceNode[];
};

export type ServiceNode = ServiceCategory | Service;

// ---------------------------------------------------------------- Foglalás

export type AppointmentStatus =
    | 'pending'
    | 'confirmed'
    | 'rejected'
    | 'expired'
    | 'cancelled'
    | 'no_show'
    | 'completed';

/** reserved: visszaigazolt foglalás jegye érkezés előtt (nincs a várólistán). */
export type TicketStatus =
    | 'reserved'
    | 'waiting'
    | 'called'
    | 'serving'
    | 'done'
    | 'void';

export type AppointmentSource = 'online' | 'staff';

export type Species = 'dog' | 'cat' | 'rabbit' | 'small_rodent' | 'other';

/** A név, a kisállatnév és az e-mail az éjszakai anonimizálás után null (kézi foglalásnál az e-mail is lehet). */
export type BookingDetails = {
    ownerName: string | null;
    petName: string | null;
    /** null: kézi foglalásnál nem adták meg. */
    returning: boolean | null;
    /** Új állatnál kötelező. */
    species: Species | null;
    email: string | null;
    note: string | null;
};

export type AppointmentTicket = {
    code: string;
    status: TicketStatus;
    arrivedAt: IsoDateTime | null;
};

export type Appointment = {
    id: number;
    publicId: string;
    staffId: number;
    serviceId: number;
    serviceName: string;
    durationMin: number;
    startsAt: IsoDateTime;
    endsAt: IsoDateTime;
    status: AppointmentStatus;
    source: AppointmentSource;
    approvalMode: ApprovalMode;
    /** Csak a saját (vagy admin) nézetben; másik orvos foglalásánál null. */
    details: BookingDetails | null;
    /** Kód és jegy csak visszaigazolás után. */
    ticket: AppointmentTicket | null;
};

/** Egy szabad kezdés az időpontrácsban (10 perces rács). */
export type SlotOption = {
    startsAt: IsoDateTime;
    endsAt: IsoDateTime;
    staffId: number;
    durationMin: number;
};

/** Egy nap kínálata egy szolgáltatásra; üres napnál a következő szabad nap. */
export type DayAvailability = {
    date: IsoDate;
    serviceId: number;
    slots: SlotOption[];
    nextAvailableDate: IsoDate | null;
};

/** A nyilvános érkezési oldal vizitje: csak ami a gazdinak kell, belső azonosító, munkatárs és állapot nélkül. */
export type ArrivalAppointment = Pick<
    Appointment,
    'serviceName' | 'durationMin' | 'startsAt' | 'endsAt' | 'ticket'
> & { details: Pick<BookingDetails, 'petName'> | null };

/**
 * Az e-mailes „Megérkeztem” oldal állapota. A megnyitás semmit nem rögzít.
 * Érkezés a kezdés előtt 10 perctől (ARRIVAL_OPENS_BEFORE_MINUTES) a tervezett végéig jelezhető.
 */
export type ArrivalState =
    | { kind: 'ready'; appointment: ArrivalAppointment }
    | {
          kind: 'too_early';
          appointment: ArrivalAppointment;
          opensAt: IsoDateTime;
      }
    | {
          kind: 'arrived';
          appointment: ArrivalAppointment;
          arrivedAt: IsoDateTime;
      }
    /** A vizit tervezett vége elmúlt, érkezés nélkül: már nem jelezhető. */
    | { kind: 'expired' }
    /** Lemondott, elutasított vagy átfoglalt foglalás régi linkje. */
    | { kind: 'invalid' };

/**
 * GET /erkezes/allapot (05/13): a telefon saját jegye. Csak becslés, a sorrendről a személyzet dönt.
 * `expected`: „kb. 10–20 perc” vagy „néhány percen belül” (a szerver formázza). Süti vagy élő jegy nélkül 404.
 */
export type WaitStatus =
    | { status: 'waiting'; ahead: number; expected: string }
    | { status: 'called' | 'serving' | 'done' | 'void' };

// ---------------------------------------------------------------- Munkatársi nap

export type DayRow =
    | { kind: 'appointment'; appointment: Appointment }
    | { kind: 'break'; startsAt: IsoDateTime; endsAt: IsoDateTime }
    | {
          kind: 'internal_window';
          startsAt: IsoDateTime;
          endsAt: IsoDateTime;
          /** Ide foglalható kategória vagy típus, pl. "Kisműtét". */
          label: string;
          free: boolean;
      }
    | { kind: 'free'; startsAt: IsoDateTime; endsAt: IsoDateTime };

export type StaffDay = {
    date: IsoDate;
    staff: StaffMember;
    shift: { startsAt: IsoDateTime; endsAt: IsoDateTime } | null;
    rows: DayRow[];
};

/** Egy nap függő kérelmeinek száma (a munkatárs nézetében). */
export type PendingDay = { date: IsoDate; count: number };

/** Megosztott prop (K7): a két nyitvatartási óránál régebben függő kérelmek; csak `overview.view` joggal, máskor `null`. */
export type PendingAlert = { count: number; oldestCreatedAt: IsoDateTime };

/** Kézi foglalás a munkatárs saját naptárába (admin: a megnyitott naptárba). POST /nap/foglalasok. */
export type ManualBooking = {
    serviceId: number;
    staffId: number;
    startsAt: IsoDateTime;
    /** Egyéni vég a naptár módból (08), 5 perces lépésben; nélküle a szolgáltatás hossza számít. */
    endsAt?: IsoDateTime;
    details: BookingDetails;
    /** A párbeszédablak megnyitásakor egyszer előállított uuid: az ismételt küldés ugyanazt a vizitet adja. */
    requestKey: string;
};

/**
 * Állapotváltás a napi nézetből vagy a várólistáról (MUSZAKI-TERV 4. fejezet zárt
 * műveletlistája: POST /vizitek/{public_id}/{muvelet}, POST /jegyek/{id}/{muvelet}).
 */
export type StaffAction =
    | {
          type: 'approve' | 'reject' | 'arrive' | 'no_show' | 'cancel';
          appointmentId: number;
          publicId: string;
      }
    | {
          type: 'reschedule';
          appointmentId: number;
          publicId: string;
          startsAt: IsoDateTime;
          staffId: number;
      }
    | { type: 'call'; ticketId: number; destination: string | null }
    | { type: 'repeat' | 'requeue' | 'start' | 'finish'; ticketId: number }
    | { type: 'void'; ticketId: number; reason: string }
    | { type: 'book'; booking: ManualBooking };

// ---------------------------------------------------------------- Váróterem

/** kiosk: a bejárati tablet adta · qr: a gazdi a saját telefonján kérte, időpont nélkül (ADR-0001). */
export type TicketSource = 'appointment' | 'kiosk' | 'qr';

/** Közös várólista eleme. Másik orvos várakozójánál csak kód és mód. */
export type QueueTicket = {
    id: number;
    code: string;
    source: TicketSource;
    status: Extract<TicketStatus, 'waiting' | 'called' | 'serving'>;
    /** Érkezés vagy kiadás ideje: a várakozás kezdete. */
    waitingSince: IsoDateTime;
    /** Saját előjegyzésnél a tervezett kezdés, egyébként null. */
    plannedStart: IsoDateTime | null;
    /** A nézőhöz tartozik: saját előjegyzés vagy általa behívott jegy. */
    isOwn: boolean;
    /** Behívottnál a célállomás, pl. "2. rendelő". */
    destination: string | null;
    /** Csak QR-ról kért jegynél: a gazdi rövid panasza. Csak a személyzet látja, a kijelző soha. */
    complaint?: string | null;
    /** Csak QR-ról kért jegynél, ha a gazdi megadta. */
    species?: Species | null;
    /**
     * Csak belső (személyzeti) foglalás jegyénél, ha a néző a vizitet láthatja: a gazdi a kódot legfeljebb e-mailben kapta,
     * ezért név szerint kell szólítani. `codeSent`: volt e-mail-cím, így a visszaigazolóban megkapta a kódot.
     */
    callByName?: {
        ownerName: string | null;
        petName: string | null;
        codeSent: boolean;
    };
};

export type CallKind = 'call' | 'repeat';

/** Behívási esemény a kijelzőnek: kizárólag kód, célállomás és idők. */
export type CallEvent = {
    sequence: number;
    ticketId: number;
    code: string;
    destination: string | null;
    calledAt: IsoDateTime;
    /** calledAt + 10 perc. */
    expiresAt: IsoDateTime;
    kind: CallKind;
    /** A jegyet azóta visszatették a sorba vagy érvénytelenítették: ez a hívás nem látszhat. */
    withdrawn?: boolean;
};

export type DisplayState = {
    current: CallEvent | null;
    /** Legfeljebb három korábbi, különböző kód, legfrissebb elöl. */
    history: CallEvent[];
};

/** GET /kijelzo/allapot: a szerver által számolt kép és a szerver ideje. */
export type DisplayStateResponse = DisplayState & { now: IsoDateTime };

export type ConnectionStatus = 'online' | 'reconnecting' | 'offline';

export type KioskState =
    | { kind: 'ready' }
    | { kind: 'issuing' }
    | { kind: 'issued'; code: string; resetAfterSeconds: number }
    /** Az admin kézi szüneteltetése, az admin szövegével. */
    | { kind: 'paused'; message: string }
    /** A nyitvatartás szerint zárva (automatikus); null: nincs közzétett következő nyitás. */
    | { kind: 'closed'; nextOpeningAt: IsoDateTime | null }
    | { kind: 'offline' }
    | { kind: 'unpaired' };

/**
 * A párosítókód ellenőrzése. A szerver dönt; hibás és lejárt kódra ugyanaz a válasz.
 * { error }: a szerver saját üzenete (pl. túl sok hibás próbálkozás).
 */
export type PairingResult = 'paired' | 'invalid' | { error: string };

// ---------------------------------------------------------------- Admin

export type StaffRole = 'admin' | 'staff';

export type Account = {
    id: number;
    name: string;
    email: string;
    role: StaffRole;
    active: boolean;
    /** Foglalható profil (külön a fióktól); null, ha nem foglalható. */
    staffId: number | null;
    /** A profil alapértelmezett rendelője (a behívás célállomása, ha a beosztás nem ad rendelőt); null, ha nincs. */
    defaultRoomId: number | null;
    /** A kézi foglalás alapértelmezett vizittípusa; null: a Szolgáltatások sorrendjének első foglalható típusa. */
    defaultServiceId?: number | null;
    lastLoginAt: IsoDateTime | null;
};

export type DeviceProfile = 'kiosk' | 'display';

export type Device = {
    id: number;
    profile: DeviceProfile;
    name: string;
    status: 'paired' | 'pairing' | 'revoked' | 'unpaired';
    pairedAt: IsoDateTime | null;
    lastSeenAt: IsoDateTime | null;
    /**
     * Folyamatban lévő párosítás: egyszer használható, rövid ideig érvényes kód. A kódot a szerver
     * csak az indítás utáni első betöltésnél adja, utána null (csak a lenyomatát tárolja).
     */
    pairing: { code: string | null; expiresAt: IsoDateTime } | null;
};

export type KioskSettings = {
    issuingPaused: boolean;
    pausedMessage: string;
};

export type WeekParity = 'odd' | 'even' | 'every';

/** Hétváltás: ISO-hétszám szerint, vagy kéthetes ciklus egy hétfőtől (annak hete páratlan). */
export type WeekParityMode = 'iso' | 'anchored';

/** 1 = hétfő … 7 = vasárnap (ISO). */
export type IsoWeekday = 1 | 2 | 3 | 4 | 5 | 6 | 7;

export type ShiftRule = {
    id: number;
    staffId: number;
    weekday: IsoWeekday;
    parity: WeekParity;
    /** Helyi óra, pl. "16:00". */
    startTime: string;
    endTime: string;
    /** Érvényesség első és utolsó napja; null: nyitott. */
    validFrom: IsoDate | null;
    validUntil: IsoDate | null;
    /** A műszak rendelője (heti váltás: páros és páratlan hétre külön szabály); null: az orvos alapértelmezettje. */
    roomId?: number | null;
};

/** Rendelő: a behívás célállomása (Admin › Beosztás › Rendelők). */
export type Room = {
    id: number;
    name: string;
};

export type ScheduleBlockKind =
    | 'opening_override'
    | 'shift_override'
    | 'break'
    | 'leave'
    | 'closure'
    | 'online_window'
    | 'internal_window';

export type ScheduleBlock = {
    id: number;
    kind: ScheduleBlockKind;
    /** null: a teljes rendelőre vonatkozik. */
    staffId: number | null;
    startsAt: IsoDateTime;
    endsAt: IsoDateTime;
    recurring: boolean;
    published: boolean;
    /** Belső sávnál a foglalható kategória vagy típus neve (megjelenítésre). */
    serviceLabel: string | null;
    /** Belső sávnál a cél kulcsa: „category:<id>” vagy „service:<id>”. */
    targetKey: string | null;
    note: string | null;
};

/** A belső speciális sáv választható célja (aktív kategória vagy nem archivált szolgáltatás). */
export type InternalTarget = {
    key: string;
    label: string;
};

export type ScheduleConflict = {
    appointmentId: number;
    /** A vizit megnyitásához (`staff.appointments.show`). */
    publicId: string;
    staffId: number;
    startsAt: IsoDateTime;
    endsAt: IsoDateTime;
    serviceName: string;
    status: Extract<AppointmentStatus, 'pending' | 'confirmed'>;
    reason: string;
};

export type OpeningHours = {
    weekday: IsoWeekday;
    startTime: string | null;
    endTime: string | null;
};

/** A foglalási levél fajtája (PHP: MailKind). */
export type MailKind =
    | 'request_received'
    | 'confirmation'
    | 'rejection'
    | 'expiry'
    | 'cancellation'
    | 'reschedule';

export type MailFailure = {
    id: number;
    appointmentId: number;
    /** Anonimizált vizitnél `null`. */
    recipient: string | null;
    kind: MailKind;
    attempts: number;
    lastError: string;
    lastAttemptAt: IsoDateTime;
};

export type MailHealth = {
    oldestPendingAt: IsoDateTime | null;
    lastBackupAt: IsoDateTime | null;
};

export type AuditEvent = {
    id: number;
    occurredAt: IsoDateTime;
    actor: string;
    action: string;
    subject: string;
};

/** Heti össznézet egy cellája: munkatárs × nap kapacitás percben. */
export type WeekCapacityCell = {
    staffId: number;
    date: IsoDate;
    bookedMin: number;
    freeMin: number;
    pendingCount: number;
};
