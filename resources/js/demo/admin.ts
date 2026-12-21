/**
 * DEMÓ – kitalált adatok, kizárólag az előnézethez. Admin felület.
 * Az össznézet napi adata a naptar.ts két munkatársi napja (staffDayMinta, staffDayProba).
 * 2027. január 13. az ISO 2. hét (páros).
 */
import { demoAt, staffMinta, staffProba } from '@/demo/clinic';
import type {
    Account,
    AuditEvent,
    Device,
    KioskSettings,
    MailFailure,
    MailHealth,
    OpeningHours,
    PendingAlert,
    Room,
    ScheduleBlock,
    ScheduleConflict,
    ShiftRule,
    WeekCapacityCell,
} from '@/types/foglalo';

export const accounts: Account[] = [
    {
        id: 1,
        name: 'Demó Rendelővezető',
        email: 'rendelovezeto@example.com',
        role: 'admin',
        active: true,
        // Az admin jogosultság nem teszi foglalható orvossá.
        staffId: null,
        defaultRoomId: null,
        lastLoginAt: demoAt('15:02'),
    },
    {
        id: 2,
        name: staffMinta.displayName,
        email: 'minta.anna@example.com',
        role: 'staff',
        active: true,
        staffId: staffMinta.id,
        defaultRoomId: 1,
        lastLoginAt: demoAt('15:55'),
    },
    {
        id: 3,
        name: staffProba.displayName,
        email: 'proba.peter@example.com',
        role: 'staff',
        active: true,
        staffId: staffProba.id,
        defaultRoomId: 2,
        lastLoginAt: demoAt('14:58'),
    },
    {
        id: 4,
        name: 'Kilépett Kolléga',
        email: 'kilepett@example.com',
        role: 'staff',
        active: false,
        staffId: null,
        defaultRoomId: null,
        lastLoginAt: '2026-11-30T17:40:00+01:00',
    },
];

export const rooms: Room[] = [
    { id: 1, name: '1. rendelő' },
    { id: 2, name: '2. rendelő' },
];

export const devices: Device[] = [
    {
        id: 1,
        profile: 'kiosk',
        name: 'Bejárati tablet',
        status: 'paired',
        pairedAt: '2027-01-04T09:12:00+01:00',
        lastSeenAt: demoAt('16:05'),
        pairing: null,
    },
    {
        id: 2,
        profile: 'display',
        name: 'Várótermi kijelző',
        status: 'pairing',
        pairedAt: null,
        lastSeenAt: null,
        // Egyszer használható, 10 percig érvényes párosítókód.
        pairing: { code: '7KR4-M3XD', expiresAt: demoAt('16:16') },
    },
    {
        id: 3,
        profile: 'display',
        name: 'Régi kijelző',
        status: 'revoked',
        pairedAt: '2026-12-01T08:30:00+01:00',
        lastSeenAt: '2027-01-08T19:58:00+01:00',
        pairing: null,
    },
];

export const kioskSettings: KioskSettings = {
    issuingPaused: false,
    pausedMessage: 'A kódkiadás most szünetel.',
};

/** Nyitvatartási minta: hétfő–péntek 10–20, szombat 10–12, vasárnap 18–20. */
export const openingHours: OpeningHours[] = [
    { weekday: 1, startTime: '10:00', endTime: '20:00' },
    { weekday: 2, startTime: '10:00', endTime: '20:00' },
    { weekday: 3, startTime: '10:00', endTime: '20:00' },
    { weekday: 4, startTime: '10:00', endTime: '20:00' },
    { weekday: 5, startTime: '10:00', endTime: '20:00' },
    { weekday: 6, startTime: '10:00', endTime: '12:00' },
    { weekday: 7, startTime: '18:00', endTime: '20:00' },
];

/** Heti minta páros/páratlan héttel. */
export const shiftRules: ShiftRule[] = [
    {
        id: 1,
        staffId: 1,
        weekday: 1,
        parity: 'every',
        startTime: '16:00',
        endTime: '19:00',
        validFrom: null,
        validUntil: null,
    },
    {
        id: 2,
        staffId: 1,
        weekday: 3,
        parity: 'every',
        startTime: '16:00',
        endTime: '19:00',
        validFrom: null,
        validUntil: null,
    },
    {
        id: 3,
        staffId: 1,
        weekday: 5,
        parity: 'odd',
        startTime: '10:00',
        endTime: '14:00',
        validFrom: null,
        validUntil: null,
    },
    {
        id: 4,
        staffId: 2,
        weekday: 3,
        parity: 'even',
        startTime: '15:00',
        endTime: '18:00',
        validFrom: null,
        validUntil: null,
    },
    {
        id: 5,
        staffId: 2,
        weekday: 2,
        parity: 'odd',
        startTime: '10:00',
        endTime: '14:00',
        validFrom: null,
        validUntil: null,
    },
    {
        id: 6,
        staffId: 2,
        weekday: 4,
        parity: 'every',
        startTime: '15:00',
        endTime: '20:00',
        validFrom: null,
        validUntil: null,
    },
];

export const scheduleBlocks: ScheduleBlock[] = [
    {
        id: 1,
        kind: 'online_window',
        staffId: 1,
        startsAt: demoAt('16:00'),
        endsAt: demoAt('19:00'),
        recurring: true,
        published: true,
        serviceLabel: null,
        targetKey: null,
        note: null,
    },
    {
        id: 2,
        kind: 'break',
        staffId: 1,
        startsAt: demoAt('16:40'),
        endsAt: demoAt('17:00'),
        recurring: true,
        published: true,
        serviceLabel: null,
        targetKey: null,
        note: null,
    },
    {
        id: 3,
        kind: 'internal_window',
        staffId: 1,
        startsAt: demoAt('17:00'),
        endsAt: demoAt('18:00'),
        recurring: false,
        published: true,
        serviceLabel: 'Kisműtét',
        targetKey: 'service:41',
        note: 'Csak személyzet foglalhat.',
    },
    {
        id: 4,
        kind: 'online_window',
        staffId: 2,
        startsAt: '2027-01-20T15:50:00+01:00',
        endsAt: '2027-01-20T18:00:00+01:00',
        recurring: false,
        published: false,
        serviceLabel: null,
        targetKey: null,
        note: 'Tervezet, még nincs közzétéve.',
    },
    {
        id: 5,
        kind: 'leave',
        staffId: 2,
        startsAt: '2027-01-25T00:00:00+01:00',
        endsAt: '2027-01-30T00:00:00+01:00',
        recurring: false,
        published: true,
        serviceLabel: null,
        targetKey: null,
        note: null,
    },
    {
        id: 6,
        kind: 'closure',
        staffId: null,
        startsAt: '2027-03-15T00:00:00+01:00',
        endsAt: '2027-03-16T00:00:00+01:00',
        recurring: false,
        published: true,
        serviceLabel: null,
        targetKey: null,
        note: 'Nemzeti ünnep, a rendelő zárva.',
    },
];

/** Új szünet 18:00–18:30 dr. Minta Anna naptárában: ütközik a függő kérelemmel, a mentés tiltott. */
export const scheduleConflicts: ScheduleConflict[] = [
    {
        appointmentId: 103,
        publicId: 'demo-01HZQ7MOGYORO',
        staffId: 1,
        startsAt: demoAt('18:00'),
        endsAt: demoAt('18:20'),
        serviceName: 'Betegvizsgálat',
        status: 'pending',
        reason: 'Az új szünet átfedi ezt a függő kérelmet.',
    },
];

export const mailFailures: MailFailure[] = [
    // Valós alak: 8 próbálkozás után végleg sikertelen, a hibaszövegben a cím helyén [cím].
    {
        id: 2,
        appointmentId: 103,
        recipient: 'proba.panna@example.test',
        kind: 'reschedule',
        attempts: 8,
        lastError:
            'Connection could not be established with host "mailpit:1025".',
        lastAttemptAt: demoAt('16:02'),
    },
    {
        id: 1,
        appointmentId: 102,
        recipient: 'teszt.elek@example.invalid',
        kind: 'confirmation',
        attempts: 8,
        lastError: '550 Mailbox unavailable: <[cím]>',
        lastAttemptAt: demoAt('15:41'),
    },
    {
        id: 3,
        appointmentId: 98,
        recipient: null,
        kind: 'cancellation',
        attempts: 8,
        lastError: '421 Service not available',
        lastAttemptAt: demoAt('09:12'),
    },
];

export const mailHealth: MailHealth = {
    oldestPendingAt: demoAt('15:41'),
    lastBackupAt: demoAt('16:00'),
};

/** Napló: művelet és kezdeményező, érzékeny szöveg nélkül. */
export const auditEvents: AuditEvent[] = [
    {
        id: 6,
        occurredAt: demoAt('16:05'),
        actor: staffMinta.displayName,
        action: 'Behívás',
        subject: 'Jegy N8T3 → 2. rendelő',
    },
    {
        id: 5,
        occurredAt: demoAt('16:03'),
        actor: staffProba.displayName,
        action: 'Behívás',
        subject: 'Jegy D6W9 → 1. rendelő',
    },
    {
        id: 4,
        occurredAt: demoAt('16:00'),
        actor: 'Gazdi (érkezési link)',
        action: 'Érkezés jelezve',
        subject: 'Foglalás #101',
    },
    {
        id: 3,
        occurredAt: demoAt('15:47'),
        actor: 'Sorszámkiadó',
        action: 'Jegy kiadva',
        subject: 'Jegy P5R2',
    },
    {
        id: 2,
        occurredAt: demoAt('15:20'),
        actor: 'Demó Rendelővezető',
        action: 'Eszköz párosítása indítva',
        subject: 'Várótermi kijelző',
    },
    {
        id: 1,
        occurredAt: '2027-01-11T10:00:00+01:00',
        actor: 'Gazdi (online)',
        action: 'Kérelem beérkezett',
        subject: 'Foglalás #103',
    },
];

/** Heti össznézet (január 11–15.): foglalt és szabad perc munkatársanként. */
export const weekCapacity: WeekCapacityCell[] = [
    {
        staffId: 1,
        date: '2027-01-11',
        bookedMin: 90,
        freeMin: 70,
        pendingCount: 0,
    },
    {
        staffId: 1,
        date: '2027-01-12',
        bookedMin: 0,
        freeMin: 0,
        pendingCount: 0,
    },
    {
        staffId: 1,
        date: '2027-01-13',
        bookedMin: 60,
        freeMin: 40,
        pendingCount: 1,
    },
    {
        staffId: 1,
        date: '2027-01-14',
        bookedMin: 0,
        freeMin: 0,
        pendingCount: 0,
    },
    {
        staffId: 1,
        date: '2027-01-15',
        bookedMin: 0,
        freeMin: 0,
        pendingCount: 0,
    },
    {
        staffId: 2,
        date: '2027-01-11',
        bookedMin: 0,
        freeMin: 0,
        pendingCount: 0,
    },
    {
        staffId: 2,
        date: '2027-01-12',
        bookedMin: 0,
        freeMin: 0,
        pendingCount: 0,
    },
    {
        staffId: 2,
        date: '2027-01-13',
        bookedMin: 30,
        freeMin: 150,
        pendingCount: 0,
    },
    {
        staffId: 2,
        date: '2027-01-14',
        bookedMin: 110,
        freeMin: 190,
        pendingCount: 1,
    },
    {
        staffId: 2,
        date: '2027-01-15',
        bookedMin: 0,
        freeMin: 0,
        pendingCount: 0,
    },
];

/** Sávjelzés (K7): egy kérelem két nyitvatartási óránál régebben vár (előző nap délelőtt érkezett). */
export const pendingAlert: PendingAlert = {
    count: 1,
    oldestCreatedAt: demoAt('10:20', '2027-01-12'),
};
