import { Link, useForm } from '@inertiajs/react';
import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatTime } from '@/lib/format';
import type { ClinicInfo, IsoDateTime, WaitStatus } from '@/types/foglalo';
import { describedBy, FieldError } from '@/components/foglalo/field';
import { PhoneLink } from '@/components/foglalo/phone-link';
import { CodeInput } from './components/qr-code-input';
import { FormAlert, TimeLine } from './components/qr-form';
import { QrLayout, QrTitle } from './components/qr-layout';
import { QrTicket } from './components/qr-ticket';
import { WaitEstimate } from './components/wait-estimate';

/**
 * A „Van időpontom” út állapota. Hibás kód–név párnál semmilyen foglalási adat nem jön:
 * a `form` állapotban nincs is ilyen mező.
 */
export type QrArrivalState =
    /** mismatch: a kód és a név együtt nem egyezik; hogy melyik a rossz, nem derül ki. */
    | { kind: 'form'; mismatch: boolean }
    /** Az érkezési időablak még nem nyílt meg (alapból a kezdés előtt 10 perctől, beállítható). */
    | { kind: 'too_early'; opensAt: IsoDateTime }
    /** A tervezett vég után, vagy a foglalás nem mára szól. */
    | { kind: 'unavailable' }
    | { kind: 'rate_limited'; retryAt: IsoDateTime }
    /** justArrived: most jelezte; különben már korábban (új érkezés nem jön létre). */
    | {
          kind: 'arrived';
          code: string;
          arrivedAt: IsoDateTime;
          justArrived: boolean;
      };

export type QrArrivalField = 'code' | 'petName';

export type QrArrivalProps = {
    state: QrArrivalState;
    clinic: ClinicInfo;
    /** GET: üres űrlap · POST: behívókód + kisállat neve (kéréskorláttal). */
    formUrl: string;
    /** Vissza a QR-belépőre. */
    entryHref: string;
    /** A szerver magyar validációs hibái (Inertia `errors`). */
    errors?: Partial<Record<QrArrivalField, string>>;
    /** Előnézeti változat: a legutóbbi beküldés nem ért célba. */
    connectionLost?: boolean;
    /** GET /erkezes/allapot: a megérkezett jegy várakozási becslése (05/13). Az előnézet nem adja. */
    statusUrl?: string;
    /** Előnézet: rögzített becslés lekérdezés nélkül. */
    waitStatus?: WaitStatus;
};

/** QR-os érkezés előjegyzéssel: behívókód + a kisállat neve, majd „Megérkeztem”. */
export default function QrArrival({
    state,
    clinic,
    formUrl,
    entryHref,
    errors = {},
    connectionLost = false,
    statusUrl,
    waitStatus,
}: QrArrivalProps) {
    return (
        <QrLayout title="Érkezés jelzése" backHref={entryHref}>
            {state.kind === 'form' && (
                <ArrivalForm
                    mismatch={state.mismatch}
                    clinic={clinic}
                    formUrl={formUrl}
                    errors={errors}
                    connectionLost={connectionLost}
                />
            )}

            {state.kind === 'too_early' && (
                <>
                    <QrTitle>Még korai jelezni az érkezést</QrTitle>
                    <TimeLine
                        label="Érkezését ettől jelezheti:"
                        time={formatTime(state.opensAt)}
                    />
                    <Button
                        asChild
                        variant="outline"
                        size="lg"
                        className="mt-6 w-full"
                    >
                        <Link href={formUrl}>Újra megpróbálom</Link>
                    </Button>
                </>
            )}

            {state.kind === 'unavailable' && (
                <>
                    <QrTitle>Ezzel a kóddal most nem jelezhet érkezést</QrTitle>
                    <p className="mt-3 text-lg text-pretty">
                        A foglalás ideje lejárt, vagy nem mára szól.
                    </p>
                    <PhoneLink phone={clinic.phone} className="mt-6" />
                </>
            )}

            {state.kind === 'rate_limited' && (
                <>
                    <QrTitle>Túl sok próbálkozás</QrTitle>
                    <p className="mt-3 text-lg text-pretty">
                        Biztonsági okból egy ideig nem jelezhet érkezést ezen az
                        oldalon.
                    </p>
                    <TimeLine
                        label="Újra próbálkozhat ekkor:"
                        time={formatTime(state.retryAt)}
                    />
                    <PhoneLink phone={clinic.phone} className="mt-6" />
                </>
            )}

            {state.kind === 'arrived' && (
                <>
                    <QrTitle>
                        {state.justArrived
                            ? 'Köszönjük, jelezte érkezését!'
                            : 'Érkezését már jelezte'}
                    </QrTitle>
                    <QrTicket
                        code={state.code}
                        timeLabel="Érkezett"
                        time={state.arrivedAt}
                    />
                    <WaitEstimate statusUrl={statusUrl} initial={waitStatus} />
                </>
            )}
        </QrLayout>
    );
}

function ArrivalForm({
    mismatch,
    clinic,
    formUrl,
    errors,
    connectionLost,
}: {
    mismatch: boolean;
    clinic: ClinicInfo;
    formUrl: string;
    errors: Partial<Record<QrArrivalField, string>>;
    connectionLost: boolean;
}) {
    const form = useForm({ code: '', petName: '' });
    const [offline, setOffline] = useState(connectionLost);
    const id = useId();
    const fieldId = (field: QrArrivalField) => `${id}-${field}`;
    const hintId = (field: QrArrivalField) => `${fieldId(field)}-sugo`;
    // Mindkét mezőnek van súgója.
    const describedByField = (field: QrArrivalField) =>
        describedBy(fieldId(field), true, errors[field]);

    return (
        <>
            <QrTitle>Jelezze az érkezését</QrTitle>
            <p className="mt-2 text-lg text-pretty">
                Adja meg a behívókódot és a kisállat nevét.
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
                {mismatch && (
                    <FormAlert title="A kód és a név nem egyezik.">
                        <p className="text-pretty">
                            Ellenőrizze mindkettőt, és próbálja újra.
                        </p>
                        <PhoneLink phone={clinic.phone} className="mt-2" />
                    </FormAlert>
                )}

                <div className="flex flex-col gap-2">
                    <label
                        htmlFor={fieldId('code')}
                        className="text-base font-semibold"
                    >
                        Behívókód
                    </label>
                    <p
                        id={hintId('code')}
                        className="-mt-1 text-pretty text-mute"
                    >
                        Négy karakter. A visszaigazoló e-mailben találja.
                    </p>
                    <CodeInput
                        id={fieldId('code')}
                        value={form.data.code}
                        onChange={(value) => form.setData('code', value)}
                        invalid={Boolean(errors.code)}
                        describedBy={describedByField('code')}
                    />
                    <FieldError
                        id={fieldId('code')}
                        error={errors.code}
                        className="text-base"
                    />
                </div>

                <div className="flex flex-col gap-2">
                    <label
                        htmlFor={fieldId('petName')}
                        className="text-base font-semibold"
                    >
                        Kisállat neve
                    </label>
                    <p
                        id={hintId('petName')}
                        className="-mt-1 text-pretty text-mute"
                    >
                        Ahogy a foglaláskor megadta.
                    </p>
                    <Input
                        id={fieldId('petName')}
                        name="petName"
                        value={form.data.petName}
                        onChange={(event) =>
                            form.setData('petName', event.target.value)
                        }
                        autoComplete="off"
                        autoCapitalize="words"
                        aria-invalid={errors.petName ? true : undefined}
                        aria-describedby={describedByField('petName')}
                        className="border-2 text-lg"
                    />
                    <FieldError
                        id={fieldId('petName')}
                        error={errors.petName}
                        className="text-base"
                    />
                </div>

                {offline && (
                    <FormAlert tone="offline" title="Nincs kapcsolat.">
                        <p className="text-pretty">
                            Az érkezés jelzése nem ment el. Ellenőrizze az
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
                    {form.processing && <Spinner className="size-7" />}
                    Megérkeztem
                </Button>
            </form>

            {/* Hibás párnál a riasztás már mutatja a telefonszámot. */}
            {!mismatch && (
                <div className="mt-8">
                    <p className="text-pretty">
                        Ha nincs meg a kódja, hívja a rendelőt:
                    </p>
                    <PhoneLink phone={clinic.phone} className="mt-2" />
                </div>
            )}
        </>
    );
}
