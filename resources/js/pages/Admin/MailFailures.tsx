import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    retry as retryMail,
    update as updateMail,
} from '@/actions/App/Http/Controllers/Admin/MailFailureController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDay, formatTime } from '@/lib/format';
import { ANONYMIZED, MAIL_KIND_LABELS } from '@/lib/labels';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { DataTable } from '@/components/foglalo/data-table';
import { describedBy, FieldError } from '@/components/foglalo/field';
import { Section } from '@/components/foglalo/section';
import { formatAgo } from '@/pages/Admin/lib';
import type { IsoDateTime, MailFailure, MailHealth } from '@/types/foglalo';

export type MailFailuresProps = {
    now: IsoDateTime;
    failures: MailFailure[];
    health: MailHealth;
    /** Előnézet: az újraküldés és a címjavítás helyben fut, végpont nélkül. */
    local?: boolean;
};

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const QUEUED = 'Újraküldés sorba állítva.';

/** Újraküldés és címjavítás a szerveren (`admin.mail-failures.*`); az előnézet (`local`) helyben utánozza. */
export default function MailFailures({
    now,
    failures: initialFailures,
    health,
    local = false,
}: MailFailuresProps) {
    const [localFailures, setFailures] = useState(initialFailures);
    // A szerveres művelet után a frissülő propsok hozzák a listát (az újraküldött sor kikerül belőle).
    const failures = local ? localFailures : initialFailures;
    const [editing, setEditing] = useState<number | null>(null);
    const [address, setAddress] = useState('');
    const [error, setError] = useState<string | null>(null);

    function dropLocally(failure: MailFailure) {
        setFailures((current) =>
            current.filter((item) => item.id !== failure.id),
        );
        setEditing(null);
        toast.success(QUEUED);
    }

    function retry(failure: MailFailure) {
        if (local) {
            dropLocally(failure);

            return;
        }

        router.post(
            retryMail.url(failure.id),
            {},
            {
                preserveScroll: true,
                onError: (server) => toast.error(server.retry),
            },
        );
    }

    function saveAddress(failure: MailFailure) {
        const value = address.trim();

        if (!EMAIL_PATTERN.test(value)) {
            setError('Adjon meg érvényes e-mail-címet, pl. nev@example.com.');

            return;
        }

        if (local) {
            dropLocally(failure);

            return;
        }

        router.patch(
            updateMail.url(failure.id),
            { recipient: value },
            {
                preserveScroll: true,
                onSuccess: () => setEditing(null),
                onError: (server) => {
                    setError(server.recipient ?? null);

                    if (server.retry) {
                        toast.error(server.retry);
                    }
                },
            },
        );
    }

    return (
        <AdminPage
            screen="mail"
            title="Levélhibák"
            chip={
                failures.length > 0
                    ? `${failures.length} sikertelen levél`
                    : undefined
            }
            className="flex flex-col gap-10"
        >
            <dl className="grid max-w-3xl gap-px overflow-hidden rounded-lg border border-line bg-line sm:grid-cols-2">
                <div className="bg-paper px-5 py-4">
                    <dt className="text-sm font-semibold text-mute">
                        Legrégebbi függő levél
                    </dt>
                    <dd className="mt-1 text-[17px]">
                        {health.oldestPendingAt ? (
                            <>
                                <span className="font-mono font-extrabold">
                                    {formatTime(health.oldestPendingAt)}
                                </span>{' '}
                                óta vár (
                                {formatAgo(health.oldestPendingAt, now)})
                            </>
                        ) : (
                            'Nincs függő levél.'
                        )}
                    </dd>
                </div>
                <div className="bg-paper px-5 py-4">
                    <dt className="text-sm font-semibold text-mute">
                        Utolsó sikeres mentés
                    </dt>
                    <dd className="mt-1 text-[17px]">
                        {health.lastBackupAt ? (
                            <>
                                {formatDay(health.lastBackupAt)}{' '}
                                <span className="font-mono font-extrabold">
                                    {formatTime(health.lastBackupAt)}
                                </span>{' '}
                                ({formatAgo(health.lastBackupAt, now)})
                            </>
                        ) : (
                            <span className="font-semibold text-urgent-ink">
                                Még nem volt sikeres mentés.
                            </span>
                        )}
                    </dd>
                </div>
            </dl>

            <Section
                id="sikertelen"
                title="Sikertelen küldések"
                description="Az átmenetileg sikertelen levelet a rendszer magától újrapróbálja; internet nélkül a levelek sorban várnak. Itt kézzel újraküldheti, vagy kijavíthatja a címet. A panasz szövege soha nem kerül levélbe."
            >
                <DataTable
                    caption="Sikertelen küldések"
                    rows={failures}
                    rowKey={(failure) => failure.id}
                    initialSort={{ key: 'lastAttempt', direction: 'desc' }}
                    empty="Nincs sikertelen küldés. Minden levél kiment."
                    columns={[
                        {
                            key: 'recipient',
                            header: 'Címzett és hiba',
                            sortValue: (failure) => failure.recipient ?? '',
                            className: 'min-w-56',
                            cell: (failure) =>
                                editing === failure.id ? (
                                    <form
                                        noValidate
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            saveAddress(failure);
                                        }}
                                        className="flex flex-col gap-2"
                                    >
                                        <label
                                            htmlFor={`cim-${failure.id}`}
                                            className="text-sm font-semibold"
                                        >
                                            Javított e-mail-cím
                                        </label>
                                        <Input
                                            id={`cim-${failure.id}`}
                                            type="email"
                                            value={address}
                                            onChange={(event) =>
                                                setAddress(event.target.value)
                                            }
                                            autoFocus
                                            aria-invalid={
                                                error ? true : undefined
                                            }
                                            aria-describedby={describedBy(
                                                `cim-${failure.id}`,
                                                null,
                                                error,
                                            )}
                                            className="bg-white"
                                        />
                                        <FieldError
                                            id={`cim-${failure.id}`}
                                            error={error}
                                        />
                                        <div className="flex flex-wrap gap-2">
                                            <Button type="submit" size="sm">
                                                Mentés és újraküldés
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setEditing(null)}
                                            >
                                                Mégse
                                            </Button>
                                        </div>
                                    </form>
                                ) : (
                                    <>
                                        <span className="font-semibold break-all">
                                            {failure.recipient ?? ANONYMIZED}
                                        </span>
                                        <span className="mt-0.5 block text-sm text-mute">
                                            {failure.lastError}
                                        </span>
                                    </>
                                ),
                        },
                        {
                            key: 'kind',
                            header: 'Levél',
                            sortValue: (failure) =>
                                MAIL_KIND_LABELS[failure.kind],
                            className: 'whitespace-nowrap',
                            cell: (failure) => (
                                <>
                                    {MAIL_KIND_LABELS[failure.kind]}
                                    <span className="block text-sm text-mute">
                                        Foglalás #{failure.appointmentId}
                                    </span>
                                </>
                            ),
                        },
                        {
                            key: 'attempts',
                            header: 'Próbálkozás',
                            sortValue: (failure) => failure.attempts,
                            cell: (failure) => (
                                <span className="font-mono font-medium">
                                    {failure.attempts}
                                </span>
                            ),
                        },
                        {
                            key: 'lastAttempt',
                            header: 'Utolsó próbálkozás',
                            sortValue: (failure) => failure.lastAttemptAt,
                            cell: (failure) => (
                                <>
                                    <span className="font-mono font-medium">
                                        {formatTime(failure.lastAttemptAt)}
                                    </span>
                                    <span className="block text-sm text-mute">
                                        {formatAgo(failure.lastAttemptAt, now)}
                                    </span>
                                </>
                            ),
                        },
                        {
                            key: 'actions',
                            header: 'Művelet',
                            className: 'text-right whitespace-nowrap',
                            // Anonimizált vizitnél nincs cím, így újraküldés és javítás sem.
                            cell: (failure) =>
                                failure.recipient === null ? null : (
                                    <div className="flex flex-wrap justify-end gap-2 lg:flex-nowrap">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => retry(failure)}
                                        >
                                            Újrapróbálás
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => {
                                                setEditing(failure.id);
                                                setAddress(
                                                    failure.recipient ?? '',
                                                );
                                                setError(null);
                                            }}
                                        >
                                            Cím javítása
                                        </Button>
                                    </div>
                                ),
                        },
                    ]}
                />
            </Section>
        </AdminPage>
    );
}
