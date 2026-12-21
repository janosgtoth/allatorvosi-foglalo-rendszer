import { usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/admin-layout';
import type { AdminLayoutProps } from '@/layouts/admin-layout';
import { overview } from '@/routes/admin';
import { index as accountsIndex } from '@/routes/admin/accounts';
import { index as devicesIndex } from '@/routes/admin/devices';
import { index as mailFailuresIndex } from '@/routes/admin/mail-failures';
import { index as scheduleIndex } from '@/routes/admin/schedule';
import { index as servicesIndex } from '@/routes/admin/services';
import { day as staffDay } from '@/routes/staff';

export type AdminScreen =
    | 'overview'
    | 'services'
    | 'schedule'
    | 'devices'
    | 'mail'
    | 'accounts'
    | 'audit';

// shortcut: előnézeti URL-ek, amíg a valódi /admin útvonalak (ATVETEL 02–04) nincsenek meg; akkor Wayfinder-útvonalakra cserélendő.
const SCREENS: { screen: AdminScreen; label: string; href: string }[] = [
    {
        screen: 'overview',
        label: 'Össznézet',
        href: '/elonezet/admin/osszesites',
    },
    {
        screen: 'services',
        label: 'Szolgáltatások',
        href: '/elonezet/admin/szolgaltatasok',
    },
    { screen: 'schedule', label: 'Beosztás', href: '/elonezet/admin/beosztas' },
    { screen: 'devices', label: 'Eszközök', href: '/elonezet/admin/eszkozok' },
    { screen: 'mail', label: 'Levélhibák', href: '/elonezet/admin/levelhibak' },
    { screen: 'accounts', label: 'Fiókok', href: '/elonezet/admin/fiokok' },
    { screen: 'audit', label: 'Napló', href: '/elonezet/admin/naplo' },
];

/** A már elkészült képernyők valódi oldala; az előnézetből a navigáció az előnézetben marad. */
const LIVE: Partial<Record<AdminScreen, string>> = {
    overview: overview.url(),
    services: servicesIndex.url(),
    schedule: scheduleIndex.url(),
    devices: devicesIndex.url(),
    mail: mailFailuresIndex.url(),
    accounts: accountsIndex.url(),
};

/** Az AdminLayout a hét admin-képernyő navigációjával; a `screen` jelöli az aktuálisat. */
export function AdminPage({
    screen,
    ...props
}: Omit<AdminLayoutProps, 'nav'> & { screen: AdminScreen }) {
    const inPreview = usePage().url.startsWith('/elonezet/');

    return (
        <AdminLayout
            nav={[
                // Vissza a belépés utáni kezdőoldalra (a sáv Admin linkjének párja).
                {
                    label: 'Napi nézet',
                    href: inPreview ? '/elonezet/naptar' : staffDay.url(),
                },
                // Élesben csak a kész képernyők füle látszik (a Naplónak még nincs útvonala).
                ...SCREENS.filter((item) => inPreview || LIVE[item.screen]).map(
                    (item) => ({
                        label: item.label,
                        href: (!inPreview && LIVE[item.screen]) || item.href,
                        current: item.screen === screen,
                    }),
                ),
            ]}
            {...props}
        />
    );
}
