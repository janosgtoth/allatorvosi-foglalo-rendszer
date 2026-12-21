import { http } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { FieldError } from '@/components/foglalo/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    formatDate,
    formatDay,
    formatDuration,
    formatTime,
    formatTimeRange,
    upperFirst,
} from '@/lib/format';
import { SPECIES_LABELS } from '@/lib/labels';
import { uuid } from '@/lib/uuid';
import { minuteOfDay, timeOfMinutes } from '@/pages/Admin/lib';
import { atMinute, endMinute, PICK_STEP } from '@/pages/Admin/overview-grid';
import { minuteSteps, timeBounds, timeError } from '../booking-times';
import { earliest } from '@/routes/staff/bookings';
import type {
    IsoDateTime,
    ManualBooking,
    Service,
    SlotOption,
    Species,
    StaffDay,
} from '@/types/foglalo';
import type { BookingRange, CalendarColumn, EarliestSlots } from '../types';
import { ChoiceGroup } from './choice-group';
import { textareaClass } from './confirm-dialog';

export type EarliestLoader = (
    serviceId: number,
    staffId: number,
) => Promise<EarliestSlots>;

/** GET /nap/legkorabbi: a szerver a személyzeti csatorna szabályaival keresi az első szabad kezdéseket (09). */
export async function fetchEarliest(
    serviceId: number,
    staffId: number,
): Promise<EarliestSlots> {
    const response = await http.getClient().request({
        method: 'get',
        url: earliest.url({
            query: { szolgaltatas: serviceId, munkatars: staffId },
        }),
        headers: { Accept: 'application/json' },
    });

    return JSON.parse(response.data) as EarliestSlots;
}

type BookingDialogProps = {
    day: StaffDay;
    /** null: „Időpont keresése” (09), kitöltött időpont nélkül, a „Legkorábbi szabad időpontok” résszel. */
    range: BookingRange | null;
    services: Service[];
    /** A foglalt orvos alapértelmezett vizittípusa; ha az időben nem foglalható, a lista első eleme van kiválasztva. */
    defaultServiceId?: number | null;
    options: Record<number, SlotOption[]>;
    /** A mai napon a szerver ideje (a kezdés legkorábban ez után lehet); más napon null. */
    now?: IsoDateTime | null;
    /** Kereséskor a választható orvosok a kínálatukkal: az orvosnak a sajátja, az adminnak minden rendelő. */
    columns: CalendarColumn[];
    loadEarliest?: EarliestLoader;
    /** Ígéretnél hamis eredményre az ablak nyitva marad a beírt adatokkal (pl. közben foglalt kezdés). */
    onSubmit: (booking: ManualBooking) => void | Promise<boolean>;
    onClose: () => void;
};

type Errors = Partial<
    Record<'start' | 'species' | 'owner' | 'pet' | 'email', string>
>;

/** Az oszlop orvosának alapértelmezett vizittípusa, ha a kínálatában van (Admin › Fiókok). */
export function defaultServiceOf(
    column: CalendarColumn | undefined,
): Service | undefined {
    return column?.bookingServices.find(
        (service) => service.id === column.defaultServiceId,
    );
}

const speciesOptions = (Object.keys(SPECIES_LABELS) as Species[]).map(
    (value) => ({
        value,
        label: SPECIES_LABELS[value],
    }),
);

/**
 * Kézi foglalás a saját naptárba. Sorból és a naptár módból (08) a kezdés és a vég két szerkeszthető mező, 5 perces
 * lépésben, a befogadó szabad sávon belül (a mai napon a jelen után); belső sávban csak az ott engedélyezett típus.
 * Alapérték: a naptár kijelölése, sorból a sáv eleje; a vég a húzásé vagy a vizittípus hossza. A szerver ellenőrzi.
 * Kitöltött időpont nélkül (09, „Időpont keresése”) orvos (adminnál), kategória és szolgáltatás után a szerver
 * legkorábbi szabad kezdései közül lehet választani, bármely napra. A rácsról vagy a sorból nyitva ez a rész nem jelenik meg,
 * mert ott az időpontot már kijelölték.
 * A személyzet által rögzített vizit azonnal visszaigazolt (KOVETELMENYEK 4.5).
 */
export function BookingDialog({
    day,
    range,
    services,
    defaultServiceId = null,
    options,
    now = null,
    columns,
    loadEarliest = fetchEarliest,
    onSubmit,
    onClose,
}: BookingDialogProps) {
    const formId = useId();
    const searching = range === null;
    const inRange = (slot: SlotOption) =>
        !range ||
        (new Date(slot.startsAt) >= new Date(range.startsAt) &&
            new Date(slot.startsAt) < new Date(range.endsAt));
    const pick = range?.pick;

    const [staffId, setStaffId] = useState(
        columns.some((column) => column.day.staff.id === day.staff.id)
            ? day.staff.id
            : (columns[0]?.day.staff.id ?? day.staff.id),
    );
    const searchColumn = columns.find(
        (column) => column.day.staff.id === staffId,
    );
    // Kereséskor az orvos alapértéke a kategóriájával együtt kiválasztva, így a legkorábbi időpontok azonnal betöltődnek.
    const [categoryId, setCategoryId] = useState<number | null>(() =>
        searching
            ? (defaultServiceOf(searchColumn)?.category?.id ?? null)
            : null,
    );
    const staffServices = searchColumn?.bookingServices ?? [];
    const categories = [
        ...new Map(
            staffServices.flatMap((service) =>
                service.category
                    ? [[service.category.id, service.category] as const]
                    : [],
            ),
        ).values(),
    ];
    const available = searching
        ? staffServices.filter((service) => service.category?.id === categoryId)
        : // Az egyéni kezdés és vég miatt szabad időbe minden nyilvános típus választható; belső sávba csak az ott foglalható.
          services.filter(
              (service) =>
                  (options[service.id] ?? []).some(inRange) ||
                  (!range?.internalLabel && service.visibility === 'public'),
          );

    const [serviceId, setServiceId] = useState(() =>
        searching
            ? (defaultServiceOf(searchColumn)?.id ?? null)
            : ((
                  available.find(
                      (service) => service.id === defaultServiceId,
                  ) ?? available[0]
              )?.id ?? null),
    );
    const [startsAt, setStartsAt] = useState<string | null>(null);
    // Sorból és naptárból: a kezdés és a vég a befogadó szabad sávon belül szerkeszthető (HH:MM, mint a time mező).
    const bounds = range
        ? timeBounds(
              minuteOfDay(range.startsAt),
              endMinute(range.endsAt),
              now ? minuteOfDay(now) : null,
          )
        : { min: 0, max: 0 };
    const durationOf = (id: number | null) =>
        available.find((s) => s.id === id)?.durationMin ?? PICK_STEP;
    const [startMinute, setStartMinute] = useState(
        pick ? minuteOfDay(pick.startsAt) : bounds.min,
    );
    const [endMinuteValue, setEndMinuteValue] = useState(() =>
        pick?.endsAt
            ? endMinute(pick.endsAt)
            : Math.min(startMinute + durationOf(serviceId), bounds.max),
    );
    // A húzott vagy kézzel állított véget a típusváltás nem írja át.
    const [endTouched, setEndTouched] = useState(Boolean(pick?.endsAt));
    const timeErr = range
        ? timeError(startMinute, endMinuteValue, bounds)
        : null;
    // A betöltött keresés a kérés kulcsával: elavult válasz nem írhatja felül a frissebbet. null: sikertelen.
    const [found, setFound] = useState<{
        key: string;
        result: EarliestSlots | null;
    } | null>(null);
    const searchKey = `${serviceId}|${staffId}`;

    useEffect(() => {
        if (!searching || serviceId === null) {
            return;
        }

        let active = true;

        loadEarliest(serviceId, staffId).then(
            (result) => active && setFound({ key: searchKey, result }),
            () => active && setFound({ key: searchKey, result: null }),
        );

        return () => {
            active = false;
        };
    }, [searching, serviceId, staffId, searchKey, loadEarliest]);

    const search = found?.key === searchKey ? found : null;
    const [returning, setReturning] = useState<'yes' | 'no' | null>(null);
    const [species, setSpecies] = useState<Species | null>(null);
    const [owner, setOwner] = useState('');
    const [pet, setPet] = useState('');
    const [email, setEmail] = useState('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    // Egyszer, megnyitáskor: az ismételt küldés (dupla kattintás, elveszett válasz) ugyanazt a vizitet adja.
    const [requestKey] = useState(uuid);
    const [sending, setSending] = useState(false);

    const service = available.find((s) => s.id === serviceId);
    const slots = search?.result?.slots ?? [];
    const chosen = slots.find((slot) => slot.startsAt === startsAt);

    async function submit(event: FormEvent) {
        event.preventDefault();

        if (sending) {
            return;
        }

        const next: Errors = {};

        if (searching && !chosen) {
            next.start = 'Válasszon kezdést!';
        }

        if (timeErr) {
            next.start = timeErr;
        }

        if (returning === 'no' && !species) {
            next.species = 'Új állatnál a faj kötelező.';
        }

        if (!owner.trim()) {
            next.owner = 'Írja be a gazdi nevét!';
        }

        if (!pet.trim()) {
            next.pet = 'Írja be a kisállat nevét!';
        }

        if (email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) {
            next.email = 'Ez nem érvényes e-mail-cím.';
        }

        setErrors(next);

        const start = searching
            ? chosen?.startsAt
            : range && atMinute(range.startsAt, startMinute);

        if (Object.keys(next).length > 0 || !start || !service) {
            return;
        }

        setSending(true);
        const booked = await onSubmit({
            serviceId: service.id,
            staffId: chosen?.staffId ?? day.staff.id,
            startsAt: start,
            ...(range
                ? { endsAt: atMinute(range.startsAt, endMinuteValue) }
                : {}),
            details: {
                ownerName: owner.trim(),
                petName: pet.trim(),
                // Kézi foglalásnál nem kötelező (felhasználói döntés): megválaszolatlanul null.
                returning: returning === null ? null : returning === 'yes',
                species: returning === 'no' ? species : null,
                email: email.trim(),
                note: note.trim() || null,
            },
            requestKey,
        });
        setSending(false);

        if (booked !== false) {
            onClose();
        }
    }

    return (
        <AppDialog
            title="Kézi foglalás"
            description={
                <>
                    {searching
                        ? `${searchColumn?.day.staff.displayName ?? day.staff.displayName} · ${chosen ? formatDate(chosen.startsAt) : 'Legkorábbi szabad időpontok'}`
                        : `${day.staff.displayName} · ${formatDate(day.date)}`}
                    {range?.internalLabel && (
                        <>
                            <br />
                            Belső sáv{' '}
                            <span className="font-mono">
                                {formatTimeRange(range.startsAt, range.endsAt)}
                            </span>
                            : csak {range.internalLabel} foglalható ide.
                        </>
                    )}
                </>
            }
            onClose={onClose}
            className="sm:max-w-3xl"
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Mégse
                    </Button>
                    <Button
                        type="submit"
                        form={formId}
                        disabled={!service || sending}
                    >
                        {sending
                            ? 'Foglalás folyamatban…'
                            : 'Időpont foglalása'}
                    </Button>
                </>
            }
        >
            {!searching &&
            (available.length === 0 || bounds.max - bounds.min < PICK_STEP) ? (
                <p>
                    Ebben az időszakban nincs szabad kezdés. Kérjük, válasszon
                    másik sort!
                </p>
            ) : (
                <form
                    id={formId}
                    noValidate
                    onSubmit={submit}
                    className="grid gap-x-8 gap-y-6 md:grid-cols-2"
                >
                    <div className="flex flex-col gap-6">
                        {searching && columns.length > 1 && (
                            <SelectField
                                id={`${formId}-orvos`}
                                label="Orvos"
                                value={staffId}
                                onChange={(value) => {
                                    const preferred = defaultServiceOf(
                                        columns.find(
                                            (column) =>
                                                column.day.staff.id === value,
                                        ),
                                    );

                                    setStaffId(value);
                                    setCategoryId(
                                        preferred?.category?.id ?? null,
                                    );
                                    setServiceId(preferred?.id ?? null);
                                    setStartsAt(null);
                                }}
                                items={columns.map((column) => ({
                                    id: column.day.staff.id,
                                    label: column.day.staff.displayName,
                                }))}
                            />
                        )}
                        {searching && (
                            <SelectField
                                id={`${formId}-kategoria`}
                                label="Kategória"
                                value={categoryId}
                                onChange={(value) => {
                                    setCategoryId(value);
                                    setServiceId(null);
                                    setStartsAt(null);
                                }}
                                items={categories.map((category) => ({
                                    id: category.id,
                                    label: category.name,
                                }))}
                            />
                        )}
                        <SelectField
                            id={`${formId}-szolg`}
                            label="Szolgáltatás"
                            value={serviceId}
                            onChange={(value) => {
                                setServiceId(value);
                                setStartsAt(null);

                                if (!endTouched) {
                                    setEndMinuteValue(
                                        Math.min(
                                            startMinute + durationOf(value),
                                            bounds.max,
                                        ),
                                    );
                                }
                            }}
                            // Sorból és naptárból a hosszt a Kezdés–Vége adja: a típus mellett félrevezetne; kereséskor a típusé.
                            items={available.map((s) => ({
                                id: s.id,
                                label: range
                                    ? s.name
                                    : `${s.name} · ${formatDuration(s.durationMin)}`,
                            }))}
                            disabled={searching && categoryId === null}
                        />

                        {searching ? (
                            <div className="flex flex-col gap-2">
                                <ChoiceGroup
                                    legend="Legkorábbi szabad időpontok"
                                    name={`${formId}-legkorabbi`}
                                    options={slots.map((slot) => ({
                                        value: slot.startsAt,
                                        label: `${upperFirst(formatDay(slot.startsAt))} · ${formatTime(slot.startsAt)}`,
                                    }))}
                                    value={startsAt}
                                    onChange={setStartsAt}
                                    error={errors.start}
                                    layout="grid"
                                />
                                <p
                                    className="text-[15px] text-pretty text-mute"
                                    aria-live="polite"
                                >
                                    {serviceId === null
                                        ? 'Válasszon kategóriát és szolgáltatást!'
                                        : !search
                                          ? 'Keresés…'
                                          : !search.result
                                            ? 'A keresés nem sikerült. Zárja be az ablakot, és próbálja újra!'
                                            : chosen
                                              ? `${formatTimeRange(chosen.startsAt, chosen.endsAt)} · ${formatDuration(chosen.durationMin)}`
                                              : slots.length === 0
                                                ? `Nincs szabad időpont ${search.result.days} napon belül.`
                                                : 'Válasszon a találatok közül!'}
                                </p>
                            </div>
                        ) : (
                            <fieldset
                                className="flex flex-col gap-2"
                                aria-describedby={`${formId}-ido-osszeg${timeErr ? ` ${formId}-ido-hiba` : ''}`}
                            >
                                <legend className="mb-2 text-base font-semibold">
                                    Időpont
                                </legend>
                                <div className="grid grid-cols-2 gap-3">
                                    <SelectField
                                        id={`${formId}-kezdes`}
                                        label="Kezdés"
                                        value={startMinute}
                                        onChange={(next) => {
                                            // A kezdés áthelyezése megtartja a vizit hosszát, amíg a szabad időbe fér.
                                            setEndMinuteValue(
                                                Math.min(
                                                    next +
                                                        endMinuteValue -
                                                        startMinute,
                                                    bounds.max,
                                                ),
                                            );
                                            setStartMinute(next);
                                        }}
                                        items={minuteSteps(
                                            bounds.min,
                                            bounds.max - PICK_STEP,
                                        ).map(timeItem)}
                                    />
                                    <SelectField
                                        id={`${formId}-vege`}
                                        label="Vége"
                                        value={endMinuteValue}
                                        onChange={(next) => {
                                            setEndMinuteValue(next);
                                            setEndTouched(true);
                                        }}
                                        items={minuteSteps(
                                            startMinute + PICK_STEP,
                                            bounds.max,
                                        ).map(timeItem)}
                                    />
                                </div>
                                <p
                                    id={`${formId}-ido-osszeg`}
                                    className="text-[15px] text-mute"
                                    aria-live="polite"
                                >
                                    {!timeErr && (
                                        <>
                                            <span className="font-mono text-ink">
                                                {timeOfMinutes(startMinute)}–
                                                {timeOfMinutes(endMinuteValue)}
                                            </span>{' '}
                                            ·{' '}
                                            {formatDuration(
                                                endMinuteValue - startMinute,
                                            )}{' '}
                                            ·{' '}
                                        </>
                                    )}
                                    Szabad:{' '}
                                    <span className="font-mono">
                                        {timeOfMinutes(bounds.min)}–
                                        {timeOfMinutes(bounds.max)}
                                    </span>
                                </p>
                                <FieldError
                                    id={`${formId}-ido`}
                                    error={timeErr}
                                />
                            </fieldset>
                        )}

                        <ChoiceGroup
                            legend={
                                <>
                                    Járt már nálunk?{' '}
                                    <span className="font-normal text-mute">
                                        (nem kötelező)
                                    </span>
                                </>
                            }
                            name={`${formId}-jart`}
                            options={[
                                { value: 'yes', label: 'Igen' },
                                { value: 'no', label: 'Nem' },
                            ]}
                            value={returning}
                            onChange={setReturning}
                            layout="grid grid-cols-2"
                        />

                        {returning === 'no' && (
                            <ChoiceGroup
                                legend="Állatfaj"
                                name={`${formId}-faj`}
                                options={speciesOptions}
                                value={species}
                                onChange={setSpecies}
                                error={errors.species}
                            />
                        )}
                    </div>

                    <div className="flex flex-col gap-6">
                        <TextField
                            id={`${formId}-gazdi`}
                            label="Gazdi neve"
                            value={owner}
                            onChange={setOwner}
                            error={errors.owner}
                            autoComplete="off"
                        />
                        <TextField
                            id={`${formId}-allat`}
                            label="Kisállat neve"
                            value={pet}
                            onChange={setPet}
                            error={errors.pet}
                            autoComplete="off"
                        />
                        <TextField
                            id={`${formId}-email`}
                            label={
                                <>
                                    E-mail-cím{' '}
                                    <span className="font-normal text-mute">
                                        (nem kötelező)
                                    </span>
                                </>
                            }
                            hint="Ide megy a visszaigazolás és a „Megérkeztem” link."
                            type="email"
                            value={email}
                            onChange={setEmail}
                            error={errors.email}
                            autoComplete="off"
                        />
                        <div className="flex flex-col gap-2">
                            <Label
                                htmlFor={`${formId}-panasz`}
                                className="text-base"
                            >
                                Panasz{' '}
                                <span className="font-normal text-mute">
                                    (nem kötelező)
                                </span>
                            </Label>
                            <textarea
                                id={`${formId}-panasz`}
                                value={note}
                                onChange={(event) =>
                                    setNote(event.target.value)
                                }
                                rows={3}
                                className={textareaClass}
                            />
                        </div>
                    </div>
                </form>
            )}
        </AppDialog>
    );
}

function SelectField({
    id,
    label,
    value,
    onChange,
    items,
    disabled,
}: {
    id: string;
    label: string;
    value: number | null;
    onChange: (value: number) => void;
    items: { id: number; label: string }[];
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor={id} className="text-base">
                {label}
            </Label>
            <Select
                value={value === null ? '' : String(value)}
                onValueChange={(next) => onChange(Number(next))}
                disabled={disabled}
            >
                <SelectTrigger id={id} className="w-full text-base">
                    <SelectValue placeholder="Válasszon…" />
                </SelectTrigger>
                <SelectContent>
                    {items.map((item) => (
                        <SelectItem key={item.id} value={String(item.id)}>
                            {item.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

/** Perc → választható időpont (az id a perc éjfél óta). */
const timeItem = (minute: number) => ({
    id: minute,
    label: timeOfMinutes(minute),
});

function TextField({
    id,
    label,
    hint,
    error,
    value,
    onChange,
    type = 'text',
    autoComplete,
}: {
    id: string;
    label: ReactNode;
    hint?: string;
    error?: string;
    value: string;
    onChange: (value: string) => void;
    type?: string;
    autoComplete?: string;
}) {
    const describedBy = [hint && `${id}-sugo`, error && `${id}-hiba`]
        .filter(Boolean)
        .join(' ');

    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor={id} className="text-base">
                {label}
            </Label>
            <Input
                id={id}
                type={type}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy || undefined}
                autoComplete={autoComplete}
            />
            {hint && (
                <p id={`${id}-sugo`} className="text-sm text-mute">
                    {hint}
                </p>
            )}
            <FieldError id={id} error={error} />
        </div>
    );
}
