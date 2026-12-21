import { Link, router } from '@inertiajs/react';
import { Monitor, Tablet } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { isDeviceOnline, useClock } from '@/lib/device-status';
import { CallCode } from '@/components/foglalo/call-code';
import { Pill } from '@/components/foglalo/status-badge';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { Button } from '@/components/ui/button';
import { DialogClose } from '@/components/ui/dialog';
import { formatDay, formatTime } from '@/lib/format';
import { DEVICE_PROFILE_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { DataTable } from '@/components/foglalo/data-table';
import { describedBy, Field } from '@/components/foglalo/field';
import { Section } from '@/components/foglalo/section';
import { formatAgo } from '@/pages/Admin/lib';
import {
    destroy as cancelPairing,
    revoke,
    store as startPairing,
} from '@/routes/admin/devices';
import { update as updateIssuing } from '@/routes/waiting-room/issuing';
import type {
    Device,
    DeviceProfile,
    IsoDateTime,
    KioskSettings,
} from '@/types/foglalo';

export type DevicesProps = {
    now: IsoDateTime;
    devices: Device[];
    kioskSettings: KioskSettings;
    /** Nyitott visszavonás-megerősítés (előnézeti változat). */
    confirmRevokeId?: number | null;
    /** A nyomtatható QR-ajtómatrica oldala. */
    stickerHref: string;
    /** A párosítás, a megszakítás és a visszavonás. Alapból a szerveren; az előnézet helyben utánozza. */
    onAction?: (action: DeviceAction) => void;
};

export type DeviceAction =
    | { type: 'pair'; profile: DeviceProfile }
    | { type: 'cancel'; deviceId: number }
    | { type: 'revoke'; deviceId: number }
    | { type: 'issuing'; paused: boolean }
    | { type: 'message'; message: string };

const PROFILES: DeviceProfile[] = ['kiosk', 'display'];
const PROFILE_ICONS = { kiosk: Tablet, display: Monitor };
const MESSAGE_MAX = 200;

const formatCountdown = (ms: number) => {
    const seconds = Math.ceil(ms / 1000);

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
};

/** A választ (új kód, állapot) a szerver adja, és a frissülő propsok hozzák. */
function performOnServer(action: DeviceAction) {
    switch (action.type) {
        case 'pair':
            router.post(
                startPairing.url(),
                { profile: action.profile },
                {
                    preserveScroll: true,
                    onError: (errors) =>
                        errors.profile && toast.error(errors.profile),
                },
            );

            return;
        case 'cancel':
            router.delete(cancelPairing.url(action.deviceId), {
                preserveScroll: true,
            });

            return;
        case 'revoke':
            router.post(
                revoke.url(action.deviceId),
                {},
                { preserveScroll: true },
            );

            return;
        case 'issuing':
        case 'message':
            // Csak a változott mező megy el: a szöveg mentése nem írja vissza a szünetet, és fordítva.
            router.put(
                updateIssuing.url(),
                action.type === 'issuing'
                    ? { paused: action.paused }
                    : { message: action.message },
                {
                    preserveScroll: true,
                    onError: (errors) => {
                        const error = errors.message ?? errors.paused;

                        if (error) {
                            toast.error(error);
                        }
                    },
                },
            );
    }
}

export default function Devices({
    now,
    devices,
    kioskSettings,
    confirmRevokeId = null,
    stickerHref,
    onAction = performOnServer,
}: DevicesProps) {
    const [revoking, setRevoking] = useState<Device | null>(
        () => devices.find((device) => device.id === confirmRevokeId) ?? null,
    );
    const clock = useClock(now);
    const revoked = devices.filter((device) => device.status === 'revoked');
    const pair = (profile: DeviceProfile) =>
        onAction({ type: 'pair', profile });

    return (
        <AdminPage
            screen="devices"
            title="Eszközök"
            className="flex flex-col gap-10"
        >
            <Section
                id="tabletek"
                title="Közös tabletek"
                description="A sorszámkiadó és a kijelző külön párosítható és visszavonható. Párosítás után újraindításkor is a saját nézetében indul. Személyzeti bejelentkezés nem marad a tableteken."
            >
                <ul className="border-t border-line">
                    {PROFILES.map((profile) => {
                        const device = devices.find(
                            (item) =>
                                item.profile === profile &&
                                item.status !== 'revoked',
                        );
                        const Icon = PROFILE_ICONS[profile];

                        return (
                            <li
                                key={profile}
                                className="grid gap-x-8 gap-y-4 border-b border-line py-5 lg:grid-cols-[15rem_minmax(0,1fr)_auto] lg:items-center"
                            >
                                <div className="flex items-start gap-3">
                                    <Icon
                                        aria-hidden="true"
                                        className="mt-0.5 size-6 shrink-0"
                                        strokeWidth={1.75}
                                    />
                                    <div>
                                        <h3 className="text-lg font-bold">
                                            {DEVICE_PROFILE_LABELS[profile]}
                                        </h3>
                                        <p className="text-[15px] text-mute">
                                            {device?.name ??
                                                'Nincs párosított eszköz'}
                                        </p>
                                    </div>
                                </div>

                                <DeviceState
                                    device={device}
                                    now={now}
                                    clock={clock}
                                />

                                <div className="flex flex-wrap gap-3 lg:justify-end">
                                    {!device || device.status === 'unpaired' ? (
                                        <Button onClick={() => pair(profile)}>
                                            Párosítás indítása
                                        </Button>
                                    ) : device.status === 'pairing' ? (
                                        <>
                                            <Button
                                                variant="outline"
                                                onClick={() => pair(profile)}
                                            >
                                                Új kód
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                onClick={() =>
                                                    onAction({
                                                        type: 'cancel',
                                                        deviceId: device.id,
                                                    })
                                                }
                                            >
                                                Párosítás megszakítása
                                            </Button>
                                        </>
                                    ) : (
                                        <Button
                                            variant="outline"
                                            onClick={() => setRevoking(device)}
                                            className="border-urgent-ink text-urgent-ink hover:bg-urgent-ink hover:text-white"
                                        >
                                            Hozzáférés visszavonása
                                        </Button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </Section>

            <KioskIssuing settings={kioskSettings} onAction={onAction} />

            <Section
                id="matrica"
                title="QR-ajtómatrica"
                description="A bejárati ajtóra kerül. Beolvasásával az előjegyzett gazdi jelezheti érkezését, az időpont nélkül érkező pedig kódot kérhet a telefonján."
            >
                <div>
                    <Button asChild variant="outline">
                        <Link href={stickerHref}>Ajtómatrica nyomtatása</Link>
                    </Button>
                </div>
            </Section>

            <Section
                id="visszavont"
                title="Visszavont eszközök"
                description="A visszavont eszköz a korábbi munkamenettel sem kap új adatot; újracsatlakozását a szerver elutasítja."
            >
                <DataTable
                    caption="Visszavont eszközök"
                    rows={revoked}
                    rowKey={(device) => device.id}
                    initialSort={{ key: 'lastSeen', direction: 'desc' }}
                    empty="Nincs visszavont eszköz."
                    columns={[
                        {
                            key: 'name',
                            header: 'Név',
                            sortValue: (device) => device.name,
                            cell: (device) => (
                                <span className="font-semibold">
                                    {device.name}
                                </span>
                            ),
                        },
                        {
                            key: 'profile',
                            header: 'Profil',
                            sortValue: (device) =>
                                DEVICE_PROFILE_LABELS[device.profile],
                            cell: (device) =>
                                DEVICE_PROFILE_LABELS[device.profile],
                        },
                        {
                            key: 'paired',
                            header: 'Párosítva',
                            cell: (device) =>
                                device.pairedAt ? (
                                    <When value={device.pairedAt} />
                                ) : (
                                    '–'
                                ),
                        },
                        {
                            key: 'lastSeen',
                            header: 'Utolsó kapcsolat',
                            sortValue: (device) => device.lastSeenAt ?? '',
                            cell: (device) =>
                                device.lastSeenAt ? (
                                    <When value={device.lastSeenAt} />
                                ) : (
                                    '–'
                                ),
                        },
                    ]}
                />
            </Section>

            <AppDialog
                open={revoking !== null}
                onClose={() => setRevoking(null)}
                title={`Visszavonás: ${revoking?.name ?? ''}`}
                description="A tablet azonnal elveszíti a hozzáférést, és a korábbi munkamenettel sem kap új adatot. Újra használni csak új párosítással lehet."
                footer={
                    <>
                        <DialogClose asChild>
                            <Button variant="outline">Mégse</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                if (revoking) {
                                    onAction({
                                        type: 'revoke',
                                        deviceId: revoking.id,
                                    });
                                }

                                setRevoking(null);
                            }}
                        >
                            Hozzáférés visszavonása
                        </Button>
                    </>
                }
            />
        </AdminPage>
    );
}

function When({ value }: { value: IsoDateTime }) {
    return (
        <>
            {formatDay(value)}{' '}
            <span className="font-mono font-medium">{formatTime(value)}</span>
        </>
    );
}

function DeviceState({
    device,
    now,
    clock,
}: {
    device: Device | undefined;
    now: IsoDateTime;
    clock: number;
}) {
    if (!device || device.status === 'unpaired') {
        return (
            <p className="text-[15px] text-mute">
                Indítson párosítást, majd írja be a kódot a tableten.
            </p>
        );
    }

    if (device.status === 'pairing' && device.pairing) {
        const remaining = new Date(device.pairing.expiresAt).getTime() - clock;
        const expired = remaining <= 0;

        return (
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                <div
                    className={cn(
                        'rounded-lg border-2 border-dashed border-ink bg-paper px-4 py-2.5',
                        expired && 'opacity-40',
                    )}
                >
                    <p className="text-sm text-mute">Párosítókód</p>
                    {device.pairing.code ? (
                        <CallCode
                            code={device.pairing.code}
                            className="text-[1.75rem]"
                        />
                    ) : (
                        <p className="max-w-56 py-1 text-[15px]">
                            A kód csak egyszer látszik. Ha nem jegyezte fel,
                            kérjen új kódot.
                        </p>
                    )}
                </div>
                <div className="flex flex-col gap-1.5">
                    {expired ? (
                        <>
                            <Pill tone="error" className="self-start">
                                Lejárt
                            </Pill>
                            <p className="text-[15px]">
                                A kód már nem használható. Kérjen új kódot.
                            </p>
                        </>
                    ) : (
                        <>
                            <Pill tone="pending" className="self-start">
                                Párosításra vár
                            </Pill>
                            <p className="text-[15px]">
                                Lejár{' '}
                                <span
                                    role="timer"
                                    className="font-mono font-extrabold"
                                >
                                    {formatCountdown(remaining)}
                                </span>{' '}
                                múlva ({formatTime(device.pairing.expiresAt)}).
                            </p>
                            <p className="text-sm text-mute">
                                A tableten nyissa meg a párosító oldalt, és írja
                                be ezt a kódot. Egyszer használható.
                            </p>
                        </>
                    )}
                </div>
            </div>
        );
    }

    const online = isDeviceOnline(device.lastSeenAt, clock);

    return (
        <div className="flex flex-col gap-1.5">
            <Pill tone={online ? 'confirmed' : 'error'} className="self-start">
                {online ? 'Kapcsolódva' : 'Nem jelentkezik'}
            </Pill>
            <p className="text-[15px] text-mute">
                Utolsó kapcsolat:{' '}
                {device.lastSeenAt ? (
                    <>
                        <span className="font-mono font-medium text-ink">
                            {formatTime(device.lastSeenAt)}
                        </span>{' '}
                        ({formatAgo(device.lastSeenAt, now)})
                    </>
                ) : (
                    'még nem volt'
                )}
                {device.pairedAt && (
                    <> · Párosítva: {formatDay(device.pairedAt)}</>
                )}
            </p>
        </div>
    );
}

function KioskIssuing({
    settings,
    onAction,
}: {
    settings: KioskSettings;
    onAction: (action: DeviceAction) => void;
}) {
    // A szünet a propból jön (más is válthatja közben); csak a szerkesztett szöveg helyi.
    const paused = settings.issuingPaused;
    const [message, setMessage] = useState(settings.pausedMessage);
    const [error, setError] = useState<string | null>(null);

    return (
        <Section
            id="kodkiadas"
            title="Kódkiadás a sorszámkiadón"
            description="Szüneteltetéskor a tablet nem ad ki új kódot, hanem a tájékoztató szöveget mutatja. Záráskor magától sem ad ki jegyet."
        >
            <div className="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="flex flex-col gap-6">
                    <div className="flex flex-wrap items-center gap-x-5 gap-y-3">
                        <p
                            role="status"
                            className="flex items-center gap-3 text-[15px]"
                        >
                            Most:
                            {paused ? (
                                <Pill tone="pending">Szünetel</Pill>
                            ) : (
                                <Pill tone="confirmed">Kódot ad ki</Pill>
                            )}
                        </p>
                        <Button
                            variant={paused ? 'default' : 'outline'}
                            onClick={() =>
                                onAction({ type: 'issuing', paused: !paused })
                            }
                        >
                            {paused
                                ? 'Kódkiadás folytatása'
                                : 'Kódkiadás szüneteltetése'}
                        </Button>
                    </div>

                    <form
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            const missing =
                                message.trim() === ''
                                    ? 'Adjon meg tájékoztató szöveget!'
                                    : null;
                            setError(missing);

                            if (!missing) {
                                onAction({ type: 'message', message });
                            }
                        }}
                        className="flex flex-col gap-4"
                    >
                        <Field
                            id="tajekoztato"
                            label="Tájékoztató szöveg szüneteltetéskor"
                            hint={`Rövid, magázó mondatok. ${message.length}/${MESSAGE_MAX} karakter.`}
                            error={error}
                        >
                            <textarea
                                id="tajekoztato"
                                rows={3}
                                maxLength={MESSAGE_MAX}
                                value={message}
                                onChange={(event) =>
                                    setMessage(event.target.value)
                                }
                                aria-invalid={error ? true : undefined}
                                aria-describedby={describedBy(
                                    'tajekoztato',
                                    true,
                                    error,
                                )}
                                className="w-full max-w-xl rounded-md border border-input bg-white px-3 py-2.5 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                            />
                        </Field>
                        <div>
                            <Button type="submit" variant="outline">
                                Szöveg mentése
                            </Button>
                        </div>
                    </form>
                </div>

                <figure className="flex flex-col gap-2">
                    <div className="rounded-lg bg-turquoise p-5">
                        <p className="rounded-lg bg-paper px-4 py-5 text-lg leading-snug font-semibold text-balance text-ink">
                            {message.trim() || 'Nincs megadva szöveg.'}
                        </p>
                    </div>
                    <figcaption className="text-sm text-mute">
                        Így látja a gazdi a tableten, amíg a kódkiadás szünetel.
                    </figcaption>
                </figure>
            </div>
        </Section>
    );
}
