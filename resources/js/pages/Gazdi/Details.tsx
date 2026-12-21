import { useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import type { ComponentProps } from 'react';
import { useId } from 'react';
import { ChoiceRadio } from '@/components/foglalo/choice-radio';
import { describedBy, FieldError } from '@/components/foglalo/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public-layout';
import { SPECIES_LABELS } from '@/lib/labels';
import { upperFirst } from '@/lib/format';
import type { Species } from '@/types/foglalo';
import { BookingHead } from './components/booking-head';
import type {
    DetailsField,
    DetailsForm,
    FieldErrors,
    SelectionLine,
} from './types';

export type DetailsProps = {
    picks: SelectionLine[];
    /** Visszalépésnél vagy hibánál a korábban beírt adatok; új foglalásnál null. */
    details: DetailsForm | null;
    /** A szerver magyar validációs hibái (Inertia `errors`). */
    errors?: FieldErrors;
    submitUrl: string;
    backHref: string;
};

const EMPTY: DetailsForm = {
    ownerName: '',
    petName: '',
    returning: null,
    species: null,
    email: '',
    note: '',
};

const FIELD_ORDER: DetailsField[] = [
    'returning',
    'ownerName',
    'petName',
    'species',
    'email',
    'note',
];

const SPECIES = Object.entries(SPECIES_LABELS) as [Species, string][];

/** „Járt már nálunk?” adatlap. Új állatnál a faj kötelező, visszatérőnél nincs ilyen mező. */
export default function Details({
    picks,
    details,
    errors = {},
    submitUrl,
    backHref,
}: DetailsProps) {
    const form = useForm<DetailsForm>(details ?? EMPTY);
    const id = useId();
    const fieldId = (field: DetailsField) => `${id}-${field}`;
    const errorId = (field: DetailsField) => `${id}-${field}-hiba`;
    // A rejtett fajmező hibája (a gazdi közben „Igen”-re váltott) nem kerül az összesítőbe.
    const errorList = FIELD_ORDER.filter(
        (field) =>
            errors[field] &&
            (field !== 'species' || form.data.returning === false),
    );
    const returningError = errors.returning ? errorId('returning') : undefined;

    const textField = (
        field: 'ownerName' | 'petName' | 'email',
        label: string,
        input: Partial<ComponentProps<'input'>>,
        hint?: string,
    ) => (
        <div className="flex flex-col gap-2">
            <label htmlFor={fieldId(field)} className="text-base font-semibold">
                {label}
            </label>
            {hint && (
                <p id={`${fieldId(field)}-sugo`} className="-mt-1 text-mute">
                    {hint}
                </p>
            )}
            <Input
                id={fieldId(field)}
                name={field}
                value={form.data[field]}
                onChange={(event) => form.setData(field, event.target.value)}
                aria-invalid={errors[field] ? true : undefined}
                aria-describedby={describedBy(
                    fieldId(field),
                    hint,
                    errors[field],
                )}
                className="border-2 text-lg"
                {...input}
            />
            <FieldError
                id={fieldId(field)}
                error={errors[field]}
                className="text-base"
            />
        </div>
    );

    return (
        <PublicLayout title="Adatok" back={{ href: backHref }}>
            <BookingHead step="details" title="Adatok" picks={picks} />

            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(submitUrl);
                }}
                className="mt-7 flex flex-col gap-6"
            >
                {errorList.length > 0 && (
                    <div
                        role="alert"
                        className="flex gap-3 rounded-lg border-2 border-urgent-ink bg-white p-4"
                    >
                        <TriangleAlert
                            aria-hidden="true"
                            className="mt-0.5 size-6 shrink-0 text-urgent-ink"
                            strokeWidth={2.25}
                        />
                        <div className="flex flex-col gap-1">
                            <p className="font-extrabold">
                                Kérjük, javítsa a megjelölt mezőket.
                            </p>
                            <ul className="flex flex-col">
                                {errorList.map((field) => (
                                    <li key={field}>
                                        <a
                                            href={`#${fieldId(field)}`}
                                            className="inline-flex min-h-12 items-center text-teal-ink underline"
                                        >
                                            {errors[field]}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}

                <fieldset
                    id={fieldId('returning')}
                    tabIndex={-1}
                    className="flex flex-col gap-2 outline-none"
                >
                    <legend className="mb-2 text-xl font-extrabold">
                        Járt már nálunk?
                    </legend>
                    <div className="grid grid-cols-2 gap-2.5">
                        <ChoiceRadio
                            name="returning"
                            checked={form.data.returning === true}
                            onChange={() => form.setData('returning', true)}
                            invalid={Boolean(errors.returning)}
                            describedBy={returningError}
                        >
                            Igen
                        </ChoiceRadio>
                        <ChoiceRadio
                            name="returning"
                            checked={form.data.returning === false}
                            onChange={() => form.setData('returning', false)}
                            invalid={Boolean(errors.returning)}
                            describedBy={returningError}
                        >
                            Nem
                        </ChoiceRadio>
                    </div>
                    <FieldError
                        id={fieldId('returning')}
                        error={errors.returning}
                        className="text-base"
                    />
                </fieldset>

                {textField('ownerName', 'Gazdi neve', {
                    autoComplete: 'name',
                })}
                {textField('petName', 'Kisállat neve', {
                    autoComplete: 'off',
                })}

                {form.data.returning === false && (
                    <fieldset
                        id={fieldId('species')}
                        tabIndex={-1}
                        className="flex flex-col gap-2 outline-none"
                    >
                        <legend className="mb-2 text-base font-semibold">
                            Állatfaj
                        </legend>
                        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                            {SPECIES.map(([value, label]) => (
                                <ChoiceRadio
                                    key={value}
                                    name="species"
                                    checked={form.data.species === value}
                                    onChange={() =>
                                        form.setData('species', value)
                                    }
                                    invalid={Boolean(errors.species)}
                                    describedBy={
                                        errors.species
                                            ? errorId('species')
                                            : undefined
                                    }
                                >
                                    {upperFirst(label)}
                                </ChoiceRadio>
                            ))}
                        </div>
                        <FieldError
                            id={fieldId('species')}
                            error={errors.species}
                            className="text-base"
                        />
                    </fieldset>
                )}

                {textField(
                    'email',
                    'E-mail-cím',
                    {
                        type: 'email',
                        inputMode: 'email',
                        autoComplete: 'email',
                        spellCheck: false,
                    },
                    'Ide küldjük a visszaigazolást.',
                )}

                <div className="flex flex-col gap-2">
                    <label
                        htmlFor={fieldId('note')}
                        className="text-base font-semibold"
                    >
                        Panasz rövid leírása{' '}
                        <span className="font-normal text-mute">
                            (nem kötelező)
                        </span>
                    </label>
                    <textarea
                        id={fieldId('note')}
                        name="note"
                        rows={3}
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                        aria-invalid={errors.note ? true : undefined}
                        aria-describedby={
                            errors.note ? errorId('note') : undefined
                        }
                        className="w-full rounded-md border-2 border-input bg-background px-3 py-2.5 text-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError
                        id={fieldId('note')}
                        error={errors.note}
                        className="text-base"
                    />
                </div>

                <Button
                    type="submit"
                    size="lg"
                    className="mt-2 w-full"
                    disabled={form.processing}
                >
                    Tovább az összesítéshez
                </Button>
            </form>
        </PublicLayout>
    );
}
