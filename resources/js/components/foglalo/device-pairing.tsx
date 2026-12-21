import { router } from '@inertiajs/react';
import { Link2Off } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { FormEvent, Ref } from 'react';
import { DeviceMessage } from '@/components/foglalo/device-message';
import { FieldError } from '@/components/foglalo/field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { PairingResult } from '@/types/foglalo';

type PairingError = 'empty' | 'invalid' | 'offline';

const ERRORS: Record<PairingError, string> = {
    empty: 'Írja be a párosítókódot!',
    invalid:
        'A kód hibás vagy lejárt. Kérjen új kódot az admin felület Eszközök oldalán.',
    offline: 'Nincs kapcsolat a szerverrel. Kérjük, próbálja újra.',
};

/** A beírt kód egységes alakja: nagybetű, szóköz és kötőjel nélkül. */
export function normalizePairingCode(code: string): string {
    return code.toUpperCase().replace(/[^A-Z0-9]/g, '');
}

/**
 * A kód beváltása a szerveren. Siker után a szerver sütiben adja az eszköztokent, és a tablet
 * saját nézetére irányít (az oldal újratölt). Elutasított kódnál a szerver üzenete, hálózati vagy
 * szerverhibánál elutasított ígéret (nincs kapcsolat).
 */
export function pairOnServer(
    url: string,
    code: string,
): Promise<PairingResult> {
    return new Promise((resolve, reject) => {
        router.post(
            url,
            { code },
            {
                // Siker után a szerver friss állapota kell, ne a párosítás előtti (visszavont) képernyőé.
                preserveState: 'errors',
                onSuccess: () => resolve('paired'),
                onError: (errors) =>
                    resolve(errors.code ? { error: errors.code } : 'invalid'),
                onHttpException: () => {
                    reject(new Error('A szerver hibával válaszolt.'));

                    return false;
                },
                onNetworkError: () => {
                    reject(new Error('Nincs kapcsolat a szerverrel.'));

                    return false;
                },
            },
        );
    });
}

export type DevicePairingProps = {
    /** A képernyő címe, pl. „Ez a tablet nincs párosítva”. */
    title: string;
    /**
     * A kód ellenőrzése a szerveren (egyszer használható, rövid ideig érvényes kód).
     * Elutasított ígéret: nincs kapcsolat.
     */
    pair: (code: string) => Promise<PairingResult>;
    /** Sikeres párosítás után: a tablet a saját nézetére vált. */
    onPaired: () => void;
    headingRef?: Ref<HTMLHeadingElement>;
    /** Előnézet: a legutóbb elutasított kód (a mező kitöltve, a hiba látszik). */
    failedCode?: string;
};

/**
 * A nem párosított tablet képernyője: a munkatárs ide írja be az admin által generált
 * párosítókódot. Személyes adat és sürgős felirat itt nincs.
 */
export function DevicePairing({
    title,
    pair,
    onPaired,
    headingRef,
    failedCode,
}: DevicePairingProps) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [code, setCode] = useState(failedCode ?? '');
    const [error, setError] = useState<string | null>(
        failedCode ? ERRORS.invalid : null,
    );
    const [submitting, setSubmitting] = useState(false);

    function fail(message: string) {
        setError(message);
        input.current?.focus();
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        const normalized = normalizePairingCode(code);

        if (submitting) {
            return;
        }

        if (!normalized) {
            fail(ERRORS.empty);

            return;
        }

        setSubmitting(true);
        void pair(normalized)
            .then(
                (result) =>
                    result === 'paired'
                        ? onPaired()
                        : fail(
                              result === 'invalid'
                                  ? ERRORS.invalid
                                  : result.error,
                          ),
                () => fail(ERRORS.offline),
            )
            .finally(() => setSubmitting(false));
    }

    return (
        <div className="grid items-center gap-10 landscape:grid-cols-2">
            <DeviceMessage
                icon={<Link2Off aria-hidden="true" className="size-16" />}
                title={title}
                headingRef={headingRef}
            >
                <p>
                    Írja be a párosítókódot, amelyet az admin felület Eszközök
                    oldalán kapott.
                </p>
            </DeviceMessage>

            <form
                noValidate
                onSubmit={submit}
                className="flex flex-col gap-4 rounded-lg border-2 border-ink bg-paper p-8"
            >
                <label htmlFor={id} className="text-2xl font-extrabold">
                    Párosítókód
                </label>
                <p id={`${id}-sugo`} className="-mt-2 text-lg text-mute">
                    8 karakter, kötőjellel vagy anélkül.
                </p>
                <input
                    ref={input}
                    id={id}
                    value={code}
                    onChange={(event) => {
                        setCode(event.target.value.toUpperCase());
                        setError(null);
                    }}
                    maxLength={9}
                    autoComplete="off"
                    autoCapitalize="characters"
                    autoCorrect="off"
                    spellCheck={false}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={`${id}-sugo${error ? ` ${id}-hiba` : ''}`}
                    className="h-20 w-full rounded-lg border-2 border-ink bg-white px-5 font-mono text-4xl font-extrabold tracking-[0.12em] uppercase aria-invalid:border-urgent-ink"
                />
                <FieldError id={id} error={error} className="text-lg" />
                <Button
                    type="submit"
                    variant="ink"
                    size="xl"
                    disabled={submitting}
                    className="mt-2 disabled:cursor-wait disabled:bg-ink/75 disabled:opacity-100"
                >
                    {submitting && <Spinner decorative className="size-7" />}
                    {submitting ? 'Ellenőrzés…' : 'Párosítás'}
                </Button>
            </form>
        </div>
    );
}
