import { useForm } from '@inertiajs/react';
import { CirclePause, Ticket } from 'lucide-react';
import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDay, formatTime, upperFirst } from '@/lib/format';
import { SPECIES_LABELS } from '@/lib/labels';
import type {
    ClinicInfo,
    IsoDateTime,
    Species,
    WaitStatus,
} from '@/types/foglalo';
import { ChoiceRadio } from '@/components/foglalo/choice-radio';
import { describedBy, FieldError } from '@/components/foglalo/field';
import { PhoneLink } from '@/components/foglalo/phone-link';
import { FormAlert, TimeLine } from './components/qr-form';
import { QrLayout, QrTitle } from './components/qr-layout';
import { QrTicket } from './components/qr-ticket';
import { WaitEstimate } from './components/wait-estimate';

/**
 * A „Nincs időpontom” út állapota. Ugyanaz a napi kódkészlet és jegy, mint a sorszámkiadón;
 * telefononként egy aktív jegy (aláírt süti), plusz IP-alapú kéréskorlát.
 */
export type QrWalkInState =
    | { kind: 'form' }
    /** Az admin kézzel szüneteltette a kódkiadást; a szöveget ő adja meg. */
    | { kind: 'paused'; message: string }
    /** Nyitvatartáson kívül; a következő nyitás, ha ismert. */
    | { kind: 'closed'; opensAt: IsoDateTime | null }
    | { kind: 'rate_limited'; retryAt: IsoDateTime }
    /** justIssued: most kapta; különben ezen a telefonon már van aktív jegye (ugyanaz a csonk). */
    | {
          kind: 'issued';
          code: string;
          issuedAt: IsoDateTime;
          justIssued: boolean;
      };

export type QrWalkInField = 'complaint' | 'species';

export type QrWalkInProps = {
    state: QrWalkInState;
    clinic: ClinicInfo;
    /** GET: űrlap (vagy a meglévő jegy) · POST: panasz + állatfaj. */
    formUrl: string;
    /** Vissza a QR-belépőre. */
    entryHref: string;
    /** A panasz leghosszabb hossza karakterben (a szerver is ellenőrzi). */
    complaintMaxLength: number;
    /** A beküldés ismételhető kulcsa (uuid): a dupla koppintás és az elveszett válasz ugyanazt a jegyet adja. */
    submissionKey: string;
    /** A szerver magyar validációs hibái (Inertia `errors`). */
    errors?: Partial<Record<QrWalkInField, string>>;
    /** Előnézeti változat: a legutóbbi beküldés nem ért célba. */
    connectionLost?: boolean;
    /** GET /erkezes/allapot: a kiadott jegy várakozási becslése (05/13). Az előnézet nem adja. */
    statusUrl?: string;
    /** Előnézet: rögzített becslés lekérdezés nélkül. */
    waitStatus?: WaitStatus;
};

const SPECIES = Object.entries(SPECIES_LABELS) as [Species, string][];

/** QR-os kódkérés időpont nélkül: rövid panasz (kötelező), állatfaj (nem kötelező). */
export default function QrWalkIn({
    state,
    clinic,
    formUrl,
    entryHref,
    complaintMaxLength,
    submissionKey,
    errors = {},
    connectionLost = false,
    statusUrl,
    waitStatus,
}: QrWalkInProps) {
    return (
        <QrLayout
            title="Kódkérés időpont nélkül"
            // Élő jeggyel a belépő ide irányít vissza (05/13), ezért ott nincs „vissza”.
            backHref={state.kind === 'issued' ? undefined : entryHref}
        >
            {state.kind === 'form' && (
                <WalkInForm
                    formUrl={formUrl}
                    complaintMaxLength={complaintMaxLength}
                    submissionKey={submissionKey}
                    errors={errors}
                    connectionLost={connectionLost}
                />
            )}

            {(state.kind === 'paused' || state.kind === 'closed') && (
                <>
                    <QrTitle>
                        <span className="flex items-start gap-3">
                            <CirclePause
                                aria-hidden="true"
                                className="mt-0.5 size-8 shrink-0"
                                strokeWidth={2.25}
                            />
                            {state.kind === 'paused'
                                ? 'Most nem kérhető kód'
                                : 'Most zárva vagyunk'}
                        </span>
                    </QrTitle>
                    {state.kind === 'paused' ? (
                        <p className="mt-3 text-lg text-pretty">
                            {state.message}
                        </p>
                    ) : (
                        state.opensAt && (
                            <>
                                <p className="mt-3 text-lg">
                                    Legközelebb ekkor nyitunk:
                                </p>
                                <p className="mt-1 text-xl font-semibold">
                                    {upperFirst(formatDay(state.opensAt))}
                                    <span className="ml-2.5 font-mono text-2xl font-extrabold">
                                        {formatTime(state.opensAt)}
                                    </span>
                                </p>
                            </>
                        )
                    )}
                    <p className="mt-4 text-lg text-pretty">
                        Ha segítség kell, hívja a rendelőt.
                    </p>
                    <PhoneLink phone={clinic.phone} className="mt-4" />
                </>
            )}

            {state.kind === 'rate_limited' && (
                <>
                    <QrTitle>Túl sok próbálkozás</QrTitle>
                    <p className="mt-3 text-lg text-pretty">
                        Erről a hálózatról egy ideig nem kérhető újabb kód.
                    </p>
                    <TimeLine
                        label="Újra próbálkozhat ekkor:"
                        time={formatTime(state.retryAt)}
                    />
                    <PhoneLink phone={clinic.phone} className="mt-6" />
                </>
            )}

            {state.kind === 'issued' && (
                <>
                    <QrTitle>
                        {state.justIssued
                            ? 'Itt a behívókódja'
                            : 'Ezen a telefonon már van kódja'}
                    </QrTitle>
                    <QrTicket
                        code={state.code}
                        timeLabel="Kiadva"
                        time={state.issuedAt}
                    >
                        <p className="mt-4 text-pretty text-mute">
                            Ha bezárja az oldalt, a matrica újbóli beolvasásával
                            ugyanezt a kódot látja.
                        </p>
                    </QrTicket>
                    <WaitEstimate statusUrl={statusUrl} initial={waitStatus} />
                </>
            )}
        </QrLayout>
    );
}

function WalkInForm({
    formUrl,
    complaintMaxLength,
    submissionKey,
    errors,
    connectionLost,
}: {
    formUrl: string;
    complaintMaxLength: number;
    submissionKey: string;
    errors: Partial<Record<QrWalkInField, string>>;
    connectionLost: boolean;
}) {
    const form = useForm<{
        complaint: string;
        species: Species | null;
        submissionKey: string;
    }>({
        complaint: '',
        species: null,
        submissionKey,
    });
    const [offline, setOffline] = useState(connectionLost);
    const id = useId();
    const complaintId = `${id}-complaint`;
    const remaining = complaintMaxLength - form.data.complaint.length;

    return (
        <>
            <QrTitle>Behívókód időpont nélkül</QrTitle>
            <p className="mt-2 text-lg text-pretty">
                Írja le röviden, mi a gond. Név és e-mail nem kell.
            </p>

            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();

                    if (form.processing) {
                        return;
                    }

                    setOffline(false);
                    form.post(formUrl, {
                        onNetworkError: () => {
                            setOffline(true);

                            return false;
                        },
                    });
                }}
                className="mt-6 flex flex-col gap-6"
            >
                <div className="flex flex-col gap-2">
                    <label
                        htmlFor={complaintId}
                        className="text-base font-semibold"
                    >
                        Mi a panasz?
                    </label>
                    <p
                        id={`${complaintId}-sugo`}
                        className="-mt-1 text-pretty text-mute"
                    >
                        Pár szó elég, például: „sántít a hátsó lábára”. Csak a
                        személyzet látja, a kijelzőn soha nem jelenik meg.
                    </p>
                    <textarea
                        id={complaintId}
                        name="complaint"
                        rows={3}
                        maxLength={complaintMaxLength}
                        value={form.data.complaint}
                        onChange={(event) =>
                            form.setData('complaint', event.target.value)
                        }
                        aria-invalid={errors.complaint ? true : undefined}
                        aria-describedby={`${describedBy(complaintId, true, errors.complaint)} ${complaintId}-szamlalo`}
                        className="w-full rounded-md border-2 border-input bg-background px-3 py-2.5 text-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <p
                        id={`${complaintId}-szamlalo`}
                        className="text-right text-sm text-mute"
                    >
                        Még{' '}
                        <span className="font-mono font-medium">
                            {remaining}
                        </span>{' '}
                        karakter írható.
                    </p>
                    <FieldError
                        id={complaintId}
                        error={errors.complaint}
                        className="text-base"
                    />
                </div>

                <fieldset className="flex flex-col gap-2">
                    <legend className="mb-2 text-base font-semibold">
                        Állatfaj{' '}
                        <span className="font-normal text-mute">
                            (nem kötelező)
                        </span>
                    </legend>
                    <div className="grid grid-cols-2 gap-2.5">
                        {SPECIES.map(([value, label]) => (
                            <ChoiceRadio
                                key={value}
                                name="species"
                                checked={form.data.species === value}
                                invalid={Boolean(errors.species)}
                                describedBy={
                                    errors.species
                                        ? `${id}-species-hiba`
                                        : undefined
                                }
                                onChange={() => form.setData('species', value)}
                            >
                                {upperFirst(label)}
                            </ChoiceRadio>
                        ))}
                    </div>
                    <FieldError
                        id={`${id}-species`}
                        error={errors.species}
                        className="text-base"
                    />
                </fieldset>

                {offline && (
                    <FormAlert tone="offline" title="Nincs kapcsolat.">
                        <p className="text-pretty">
                            A kódkérés nem ment el. Ellenőrizze az
                            internetkapcsolatot, majd nyomja meg újra a gombot.
                        </p>
                    </FormAlert>
                )}

                <Button
                    type="submit"
                    size="xl"
                    className="w-full disabled:cursor-wait disabled:opacity-100"
                    disabled={form.processing}
                    aria-busy={form.processing || undefined}
                >
                    {form.processing ? (
                        <Spinner className="size-7" />
                    ) : (
                        <Ticket aria-hidden="true" />
                    )}
                    Kódot kérek
                </Button>
                <p className="-mt-2 text-pretty text-mute">
                    Egy telefonon egyszerre egy kód kérhető.
                </p>
            </form>
        </>
    );
}
