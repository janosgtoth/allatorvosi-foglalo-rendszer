import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Pill } from '@/components/foglalo/status-badge';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { Button } from '@/components/ui/button';
import { DialogClose } from '@/components/ui/dialog';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    store as storeAccount,
    update as updateAccount,
} from '@/actions/App/Http/Controllers/Admin/AccountController';
import { formatDay, formatTime } from '@/lib/format';
import { ROLE_LABELS } from '@/lib/labels';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { DataTable } from '@/components/foglalo/data-table';
import { describedBy, Field } from '@/components/foglalo/field';
import { Section } from '@/components/foglalo/section';
import type { Account, Room, StaffMember, StaffRole } from '@/types/foglalo';

/** A foglalható profil a választható alapértelmezett vizittípusokkal (a Szolgáltatások sorrendjében). */
type AccountProfile = StaffMember & {
    services?: { id: number; name: string }[];
};

export type AccountsProps = {
    accounts: Account[];
    /** A foglalható profilok (a fióktól külön adat). */
    staff: AccountProfile[];
    /** Az alapértelmezett rendelő választéka (Admin › Beosztás › Rendelők). */
    rooms?: Room[];
    /** Nyitott „Új fiók” ablak (előnézeti változat). */
    openCreate?: boolean;
    /** Előnézet: a mentés helyben fut, a szerver nem kap kérést. */
    local?: boolean;
};

const BLANK_FORM: AccountForm = {
    id: null,
    name: '',
    email: '',
    role: 'staff',
    active: true,
    bookable: false,
    displayName: '',
    roomId: null,
    defaultServiceId: null,
};

type AccountForm = {
    id: number | null;
    name: string;
    email: string;
    role: StaffRole;
    active: boolean;
    bookable: boolean;
    displayName: string;
    roomId: number | null;
    defaultServiceId: number | null;
};

type FormErrors = Partial<
    Record<'name' | 'email' | 'displayName' | 'room' | 'defaultService', string>
>;

/** A Select üres értéke („Nincs megadva”): a Radix nem enged üres szöveget. */
const NO_DEFAULT = 'nincs';

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** Mentés a szerveren (`admin.accounts.*`, meghívólevéllel); az előnézet (`local`) helyben utánozza. */
export default function Accounts({
    accounts: initialAccounts,
    staff: initialStaff,
    rooms = [],
    openCreate = false,
    local = false,
}: AccountsProps) {
    const [localAccounts, setAccounts] = useState(initialAccounts);
    const [localProfiles, setProfiles] = useState(initialStaff);
    // A szerveres mentés után a frissülő propsok hozzák a listát.
    const accounts = local ? localAccounts : initialAccounts;
    const profiles = local ? localProfiles : initialStaff;
    const [form, setForm] = useState<AccountForm | null>(
        openCreate ? BLANK_FORM : null,
    );
    const [errors, setErrors] = useState<FormErrors>({});
    // Kérés közben a Mentés tiltva: a dupla kattintás különben téves „már van fiók” hibát adna.
    const [saving, setSaving] = useState(false);
    const profileName = (id: number | null) =>
        profiles.find((profile) => profile.id === id)?.displayName ?? null;
    // Csak meglévő, aktív profilnak: az új profilhoz a Szolgáltatások oldalon rendelhető vizittípus.
    const editedStaffId = accounts.find(
        (account) => account.id === form?.id,
    )?.staffId;
    const serviceChoices =
        profiles.find((profile) => profile.id === editedStaffId)?.services ??
        [];

    function open(account: Account | null) {
        setErrors({});
        setForm(
            account
                ? {
                      id: account.id,
                      name: account.name,
                      email: account.email,
                      role: account.role,
                      active: account.active,
                      bookable: account.staffId !== null,
                      displayName: profileName(account.staffId) ?? account.name,
                      roomId: account.defaultRoomId,
                      // Ha a típust azóta elvették az orvostól, üres: egy régi érték ne akassza meg a mentést.
                      defaultServiceId: profiles
                          .find((profile) => profile.id === account.staffId)
                          ?.services?.some(
                              (service) =>
                                  service.id === account.defaultServiceId,
                          )
                          ? (account.defaultServiceId ?? null)
                          : null,
                  }
                : BLANK_FORM,
        );
    }

    function save(current: AccountForm) {
        const found: FormErrors = {};
        const email = current.email.trim().toLowerCase();

        if (current.name.trim() === '') {
            found.name = 'Adja meg a nevet!';
        }

        if (!EMAIL_PATTERN.test(email)) {
            found.email = 'Adjon meg érvényes e-mail-címet!';
        } else if (
            accounts.some(
                (account) =>
                    account.email === email && account.id !== current.id,
            )
        ) {
            found.email = 'Ezzel a címmel már van fiók.';
        }

        if (current.bookable && current.displayName.trim() === '') {
            found.displayName = 'Adja meg, milyen néven jelenjen meg!';
        }

        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        if (!local) {
            const payload = {
                name: current.name.trim(),
                email,
                role: current.role,
                active: current.active,
                bookable: current.bookable,
                display_name: current.displayName.trim(),
                default_room_id: current.roomId,
                default_service_id: current.defaultServiceId,
            };
            const options = {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setForm(null),
                onError: (server: Record<string, string>) => {
                    setErrors({
                        name: server.name,
                        email: server.email,
                        displayName: server.display_name,
                        room: server.default_room_id,
                        defaultService: server.default_service_id,
                    });

                    // Az önkizárás tiltása (szerepkör, aktív) és az élő vizitek miatti elutasítás nem mezőhöz kötött.
                    const general =
                        server.role ?? server.active ?? server.bookable;

                    if (general) {
                        toast.error(general);
                    }
                },
            };

            if (current.id === null) {
                router.post(storeAccount.url(), payload, options);
            } else {
                router.patch(updateAccount.url(current.id), payload, options);
            }

            return;
        }

        const existing = accounts.find((account) => account.id === current.id);
        const staffId = current.bookable
            ? (existing?.staffId ?? Date.now())
            : null;

        if (staffId !== null) {
            setProfiles((list) => [
                ...list.filter((profile) => profile.id !== staffId),
                { id: staffId, displayName: current.displayName.trim() },
            ]);
        }

        const account: Account = {
            id: current.id ?? Date.now(),
            name: current.name.trim(),
            email,
            role: current.role,
            active: current.active,
            staffId,
            defaultRoomId: current.roomId,
            defaultServiceId: current.defaultServiceId,
            lastLoginAt: existing?.lastLoginAt ?? null,
        };

        setAccounts((list) =>
            existing
                ? list.map((item) => (item.id === account.id ? account : item))
                : [...list, account],
        );
        setForm(null);
        toast.success(
            existing
                ? `Mentve: ${account.name}`
                : `Fiók létrehozva: ${account.name}. A jelszóbeállító levél elment.`,
        );
    }

    return (
        <AdminPage screen="accounts" title="Fiókok">
            <Section
                id="fiokok"
                title="Munkatársi fiókok"
                description="Nincs nyilvános regisztráció: fiókot csak az admin hoz létre. A fiók a belépéshez kell; a foglalható profil külön adat, ettől jelenik meg a munkatárs a naptárban."
                actions={
                    <Button onClick={() => open(null)}>
                        <Plus aria-hidden="true" />
                        Új fiók
                    </Button>
                }
            >
                <DataTable
                    caption="Munkatársi fiókok"
                    rows={accounts}
                    rowKey={(account) => account.id}
                    initialSort={{ key: 'name', direction: 'asc' }}
                    columns={[
                        {
                            key: 'name',
                            header: 'Név és e-mail',
                            sortValue: (account) => account.name,
                            cell: (account) => (
                                <>
                                    <span className="font-semibold">
                                        {account.name}
                                    </span>
                                    <span className="block text-sm break-words text-mute">
                                        {account.email}
                                    </span>
                                </>
                            ),
                        },
                        {
                            key: 'role',
                            header: 'Szerepkör',
                            sortValue: (account) => ROLE_LABELS[account.role],
                            cell: (account) => ROLE_LABELS[account.role],
                        },
                        {
                            key: 'profile',
                            header: 'Foglalható profil',
                            sortValue: (account) =>
                                profileName(account.staffId) ?? '',
                            cell: (account) =>
                                profileName(account.staffId) ?? (
                                    <span className="text-mute">Nincs</span>
                                ),
                        },
                        {
                            key: 'active',
                            header: 'Állapot',
                            sortValue: (account) => (account.active ? 0 : 1),
                            cell: (account) =>
                                account.active ? (
                                    <Pill tone="confirmed">Aktív</Pill>
                                ) : (
                                    <Pill tone="muted">Inaktív</Pill>
                                ),
                        },
                        {
                            key: 'lastLogin',
                            header: 'Utolsó belépés',
                            sortValue: (account) => account.lastLoginAt ?? '',
                            cell: (account) =>
                                account.lastLoginAt ? (
                                    <>
                                        {formatDay(account.lastLoginAt)}{' '}
                                        <span className="font-mono font-medium">
                                            {formatTime(account.lastLoginAt)}
                                        </span>
                                    </>
                                ) : (
                                    <span className="text-mute">Még nem</span>
                                ),
                        },
                        {
                            key: 'edit',
                            header: 'Művelet',
                            className: 'text-right',
                            cell: (account) => (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => open(account)}
                                    aria-label={`${account.name} szerkesztése`}
                                >
                                    Szerkesztés
                                </Button>
                            ),
                        },
                    ]}
                />
            </Section>

            <AppDialog
                open={form !== null}
                onClose={() => setForm(null)}
                title={form?.id ? 'Fiók szerkesztése' : 'Új fiók'}
                description={
                    form?.id
                        ? undefined
                        : 'A munkatárs e-mailben kap egy linket, amellyel beállítja a jelszavát.'
                }
                footer={
                    <>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Mégse
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            form="fiok-urlap"
                            disabled={saving}
                        >
                            {form?.id ? 'Mentés' : 'Fiók létrehozása'}
                        </Button>
                    </>
                }
            >
                {form && (
                    <form
                        id="fiok-urlap"
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            save(form);
                        }}
                        className="flex flex-col gap-5"
                    >
                        <Field id="fiok-nev" label="Név" error={errors.name}>
                            <Input
                                id="fiok-nev"
                                value={form.name}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        name: event.target.value,
                                    })
                                }
                                autoComplete="off"
                                aria-invalid={errors.name ? true : undefined}
                                aria-describedby={describedBy(
                                    'fiok-nev',
                                    null,
                                    errors.name,
                                )}
                            />
                        </Field>
                        <Field
                            id="fiok-email"
                            label="E-mail-cím"
                            error={errors.email}
                        >
                            <Input
                                id="fiok-email"
                                type="email"
                                value={form.email}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        email: event.target.value,
                                    })
                                }
                                autoComplete="off"
                                aria-invalid={errors.email ? true : undefined}
                                aria-describedby={describedBy(
                                    'fiok-email',
                                    null,
                                    errors.email,
                                )}
                            />
                        </Field>
                        <Field
                            id="fiok-szerep"
                            label="Szerepkör"
                            hint="Az admin minden naptárt és beállítást kezel."
                        >
                            <Select
                                value={form.role}
                                onValueChange={(role) =>
                                    setForm({
                                        ...form,
                                        role: role as StaffRole,
                                    })
                                }
                            >
                                <SelectTrigger
                                    id="fiok-szerep"
                                    aria-describedby={describedBy(
                                        'fiok-szerep',
                                        true,
                                    )}
                                    className="w-full text-[15px]"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(ROLE_LABELS).map(
                                        ([value, label]) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {label}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                        </Field>

                        <div className="flex flex-col gap-1">
                            <label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg px-1 hover:bg-ground">
                                <Checkbox
                                    checked={form.active}
                                    onCheckedChange={(checked) =>
                                        setForm({
                                            ...form,
                                            active: checked === true,
                                        })
                                    }
                                />
                                <span className="text-[15px]">
                                    Aktív: be tud jelentkezni
                                </span>
                            </label>
                            <label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg px-1 hover:bg-ground">
                                <Checkbox
                                    checked={form.bookable}
                                    onCheckedChange={(checked) =>
                                        setForm({
                                            ...form,
                                            bookable: checked === true,
                                            displayName:
                                                form.displayName || form.name,
                                        })
                                    }
                                />
                                <span className="text-[15px]">
                                    {form.role === 'admin'
                                        ? 'Rendel is: saját naptárat kap, és orvosként foglalható'
                                        : 'Foglalható profil: megjelenik a naptárban'}
                                </span>
                            </label>
                        </div>

                        {form.bookable && (
                            <>
                                <Field
                                    id="fiok-profil"
                                    label="Megjelenített név a naptárban"
                                    hint="Ezt a nevet látja a gazdi is, pl. „dr. Minta Anna”."
                                    error={errors.displayName}
                                >
                                    <Input
                                        id="fiok-profil"
                                        value={form.displayName}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                displayName: event.target.value,
                                            })
                                        }
                                        autoComplete="off"
                                        aria-invalid={
                                            errors.displayName
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={describedBy(
                                            'fiok-profil',
                                            true,
                                            errors.displayName,
                                        )}
                                    />
                                </Field>
                                <Field
                                    id="fiok-rendelo"
                                    label="Alapértelmezett rendelő (nem kötelező)"
                                    hint={
                                        rooms.length > 0
                                            ? 'Behíváskor ez a célállomás, ha a beosztás nem ad rendelőt; behíváskor átírható.'
                                            : 'Rendelőt az Admin › Beosztás oldalon lehet felvenni.'
                                    }
                                    error={errors.room}
                                >
                                    <Select
                                        value={
                                            form.roomId === null
                                                ? NO_DEFAULT
                                                : String(form.roomId)
                                        }
                                        onValueChange={(value) =>
                                            setForm({
                                                ...form,
                                                roomId:
                                                    value === NO_DEFAULT
                                                        ? null
                                                        : Number(value),
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            id="fiok-rendelo"
                                            aria-invalid={
                                                errors.room ? true : undefined
                                            }
                                            aria-describedby={describedBy(
                                                'fiok-rendelo',
                                                true,
                                                errors.room,
                                            )}
                                            className="w-full text-[15px]"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NO_DEFAULT}>
                                                Nincs megadva
                                            </SelectItem>
                                            {rooms.map((room) => (
                                                <SelectItem
                                                    key={room.id}
                                                    value={String(room.id)}
                                                >
                                                    {room.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                {serviceChoices.length > 0 && (
                                    <Field
                                        id="fiok-vizittipus"
                                        label="Alapértelmezett vizittípus (nem kötelező)"
                                        hint="Kézi foglaláskor ez van kiválasztva, ha az adott időben foglalható. Üresen a Szolgáltatások oldal első vizittípusa."
                                        error={errors.defaultService}
                                    >
                                        <Select
                                            value={
                                                form.defaultServiceId === null
                                                    ? NO_DEFAULT
                                                    : String(
                                                          form.defaultServiceId,
                                                      )
                                            }
                                            onValueChange={(value) =>
                                                setForm({
                                                    ...form,
                                                    defaultServiceId:
                                                        value === NO_DEFAULT
                                                            ? null
                                                            : Number(value),
                                                })
                                            }
                                        >
                                            <SelectTrigger
                                                id="fiok-vizittipus"
                                                aria-invalid={
                                                    errors.defaultService
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={describedBy(
                                                    'fiok-vizittipus',
                                                    true,
                                                    errors.defaultService,
                                                )}
                                                className="w-full text-[15px]"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NO_DEFAULT}>
                                                    Nincs megadva
                                                </SelectItem>
                                                {serviceChoices.map(
                                                    (service) => (
                                                        <SelectItem
                                                            key={service.id}
                                                            value={String(
                                                                service.id,
                                                            )}
                                                        >
                                                            {service.name}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </Field>
                                )}
                            </>
                        )}
                    </form>
                )}
            </AppDialog>
        </AdminPage>
    );
}
