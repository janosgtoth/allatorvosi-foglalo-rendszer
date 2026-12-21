/**
 * A munkatársi napi nézet helyi típusai (04-es jegy). A műveletek típusa (StaffAction) a
 * közös @/types/foglalo-ban van.
 */
import type { DisplayStatus } from '@/lib/device-status';
import type { CommandDialog } from '@/lib/staff-commands';
import type {
    ConnectionStatus,
    IsoDate,
    IsoDateTime,
    KioskSettings,
    PendingDay,
    QueueTicket,
    Service,
    SlotOption,
    StaffDay,
    StaffMember,
} from '@/types/foglalo';

/** Egy nap sorából indított kézi foglalás: csak ebbe a tartományba eső kezdés választható. */
export type BookingRange = {
    startsAt: IsoDateTime;
    endsAt: IsoDateTime;
    /** Belső sávnál a foglalható kategória vagy típus, pl. „Kisműtét”. */
    internalLabel: string | null;
    /** A naptár módban kijelölt kezdés; a vég null kattintásnál (a vizittípus hossza számít), húzásnál a kijelölés vége. */
    pick?: { startsAt: IsoDateTime; endsAt: IsoDateTime | null };
};

/** Egy munkatárs oszlopa a naptár módban, a saját foglalási kínálatával. */
export type CalendarColumn = {
    day: StaffDay;
    bookingServices: Service[];
    bookingOptions: Record<number, SlotOption[]>;
    /** Az orvos alapértelmezett vizittípusa (Admin › Fiókok); csak a kínálatban lévő érvényes. */
    defaultServiceId?: number | null;
};

export type NaptarDialog =
    | CommandDialog
    /** `staffId`: a naptár módban választott oszlop; nélküle a megnyitott nap munkatársa. `range: null`: „Időpont keresése” (09). */
    | { kind: 'book'; range: BookingRange | null; staffId?: number }
    /** A naptár módban a vizit részletei és műveletei (a listában a sor nyílik le). */
    | { kind: 'details'; appointmentId: number };

/** GET /vizitek/{public_id}/atfoglalas?nap=&munkatars= válasza: csak időpontok és azonosítók. */
export type RescheduleOptions = {
    date: IsoDate;
    staffId: number;
    slots: SlotOption[];
};

/** GET /nap/legkorabbi?szolgaltatas=&munkatars= válasza (09): az első szabad kezdések `days` napon belül. */
export type EarliestSlots = {
    days: number;
    slots: SlotOption[];
};

/** A napi nézet szerveroldali propsai (GET /nap?datum=…). */
export type NaptarDayProps = {
    day: StaffDay;
    /** A rendelő helyi mai napja (a „Ma” gombhoz és az érkeztetéshez). */
    today: IsoDate;
    /** A szerver ideje a lekéréskor (várakozási idő, „Nem jelent meg” engedélyezése). */
    now: IsoDateTime;
    queue: QueueTicket[];
    /** A munkatárs függő kérelmei naponként (ma és később, dátum szerint növekvő). */
    pendingDays: PendingDay[];
    /** A munkatárs által kézzel foglalható szolgáltatások. */
    bookingServices: Service[];
    /** A szerver által számolt szabad kezdések szolgáltatás-azonosító szerint. */
    bookingOptions: Record<number, SlotOption[]>;
    /** A megnyitott naptár orvosának alapértelmezett vizittípusa (Admin › Fiókok). */
    defaultServiceId?: number | null;
    /** A célállomás alapértéke: a mostani műszakban utoljára használt, különben a beosztás szerinti rendelő. */
    defaultDestination: string | null;
    /** A választható célállomások (Admin › Beosztás › Rendelők); üresen a célállomás szabad szöveg. */
    rooms?: string[];
    /** A sorszámkiadó kézi szüneteltetése (a várólista kapcsolója, K1). */
    issuing: KioskSettings;
    connection: ConnectionStatus;
    /** Megnyitott részletek (előnézet, mélylink). */
    initialExpandedId?: number | null;
    /** Megnyitott párbeszédablak (előnézet). */
    initialDialog?: NaptarDialog | null;
    /** Csak adminnak: a választható naptárak (munkatárs-szűrő, ?munkatars=ID). */
    staffOptions?: StaffMember[] | null;
    /** Csak adminnak: a naptár mód oszlopai, minden rendelő munkatárs; a munkatárs csak a saját `day`-ét kapja. */
    calendar?: CalendarColumn[] | null;
    /** A várótermi kijelző állapota; csak behívási joggal (null: nincs jog, nem jelenik meg figyelmeztetés). */
    displayStatus?: DisplayStatus | null;
};
