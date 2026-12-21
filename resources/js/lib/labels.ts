/**
 * Az összes magyar felirat a kódbeli értékekhez (állapotok, fajok, eszközök, beosztás).
 * Egy helyen, hogy az öt felület ugyanazt a szót használja (PRODUCT.md szóhasználat).
 */
import type {
    ApprovalMode,
    AppointmentStatus,
    DeviceProfile,
    IsoWeekday,
    MailKind,
    ScheduleBlockKind,
    Species,
    StaffRole,
    TicketSource,
    TicketStatus,
    WeekParity,
} from '@/types/foglalo';

/** Az éjszakai anonimizálás után a név, a kisállatnév és az e-mail helyén áll. */
export const ANONYMIZED = '(anonimizálva)';

export const APPOINTMENT_STATUS_LABELS: Record<AppointmentStatus, string> = {
    pending: 'Jóváhagyásra vár',
    confirmed: 'Visszaigazolva',
    rejected: 'Elutasítva',
    expired: 'Lejárt',
    cancelled: 'Lemondva',
    no_show: 'Nem jelent meg',
    completed: 'Ellátva',
};

/** A reserved (érkezés előtti) jegy nem jelenik meg önálló állapotként. */
export const TICKET_STATUS_LABELS: Record<
    Exclude<TicketStatus, 'reserved'>,
    string
> = {
    waiting: 'Megérkezett',
    called: 'Behívva',
    serving: 'Ellátás alatt',
    done: 'Ellátva',
    void: 'Érvénytelenítve',
};

export const TICKET_SOURCE_LABELS: Record<TicketSource, string> = {
    appointment: 'Előjegyzés',
    kiosk: 'Időpont nélkül',
    qr: 'QR, időpont nélkül',
};

/** Az új állat fajának kezdő listája (KOVETELMENYEK 4.3). */
export const SPECIES_LABELS: Record<Species, string> = {
    dog: 'kutya',
    cat: 'macska',
    rabbit: 'nyúl',
    small_rodent: 'kisrágcsáló',
    other: 'egyéb',
};

export const APPROVAL_MODE_LABELS: Record<ApprovalMode, string> = {
    manual: 'Kézi jóváhagyás',
    auto: 'Automatikus visszaigazolás',
};

export const DEVICE_PROFILE_LABELS: Record<DeviceProfile, string> = {
    kiosk: 'Sorszámkiadó',
    display: 'Behívókijelző',
};

export const ROLE_LABELS: Record<StaffRole, string> = {
    admin: 'Admin',
    staff: 'Munkatárs',
};

export const MAIL_KIND_LABELS: Record<MailKind, string> = {
    request_received: 'Kérelem átvétele',
    confirmation: 'Visszaigazolás',
    rejection: 'Elutasítás',
    expiry: 'Lejárt kérelem',
    cancellation: 'Lemondás',
    reschedule: 'Átfoglalás',
};

export const SCHEDULE_BLOCK_LABELS: Record<ScheduleBlockKind, string> = {
    opening_override: 'Eltérő nyitvatartás',
    shift_override: 'Egyedi műszak',
    break: 'Szünet',
    leave: 'Szabadság',
    closure: 'Zárás',
    online_window: 'Online sáv',
    internal_window: 'Belső speciális sáv',
};

export const WEEK_PARITY_LABELS: Record<WeekParity, string> = {
    every: 'minden héten',
    odd: 'páratlan héten',
    even: 'páros héten',
};

export const WEEKDAY_LABELS: Record<IsoWeekday, string> = {
    1: 'hétfő',
    2: 'kedd',
    3: 'szerda',
    4: 'csütörtök',
    5: 'péntek',
    6: 'szombat',
    7: 'vasárnap',
};
