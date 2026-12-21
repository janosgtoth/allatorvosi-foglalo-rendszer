import { Head, Link, router, usePage } from '@inertiajs/react';
import { LayoutDashboard, LogOut, Settings, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import { ConnectionState } from '@/components/foglalo/connection-state';
import { Logo } from '@/components/foglalo/logo';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import { overview } from '@/routes/admin';
import { day } from '@/routes/staff';
import { edit as editProfile } from '@/routes/profile';
import type { User } from '@/types';
import type { ConnectionStatus } from '@/types/foglalo';

export type StaffBarProps = {
    /** A sáv címe és a lap h1-e, pl. „Mai nap · január 13., szerda”. */
    title: string;
    /** A dátumváltó helye (pl. előző/következő nap, „Ma”, dátumválasztó; `Button variant="onBar"`). */
    dateSwitcher?: ReactNode;
    /** Jobb oldali jelzés-chip. Szöveget `BarChip`-be csomagol, más elemet változatlanul tesz ki. */
    chip?: ReactNode;
};

export type StaffLayoutProps = StaffBarProps & {
    children: ReactNode;
    /** A böngészőfül címe; alapból a `title`. */
    documentTitle?: string;
    /** A sáv alatti kapcsolatjelző; online-nál nem látszik. */
    connection?: ConnectionStatus;
    /** A tartalom (main) osztályai; alapból nincs belső margó. */
    className?: string;
};

/**
 * A személyzeti és az admin keret közös oszlopa (80 rem): a sáv sora, a fülsor és a tartalom ehhez igazodik, széles
 * kijelzőn középen áll. A napi nézet sorai és a várólista, illetve az Össznézet két-három 34 rem-es oszlopa ebben elfér.
 */
export const FRAME = 'mx-auto w-full max-w-7xl';

/** Fehér chip a mélytürkiz sávon (mélytürkiz szöveg, 4,86:1); `href`-fel link, 48 px magas. */
export function BarChip({
    children,
    href,
}: {
    children: ReactNode;
    href?: string;
}) {
    const base =
        'inline-flex items-center rounded-full bg-white px-4 text-sm font-semibold whitespace-nowrap text-teal';

    return href ? (
        <Link href={href} className={cn(base, 'min-h-12 hover:bg-paper')}>
            {children}
        </Link>
    ) : (
        <span className={cn(base, 'min-h-9')}>{children}</span>
    );
}

/**
 * A bejelentkezett munkatárs menüje a sáv jobb szélén: beállítások és kijelentkezés.
 * 1280 px alatt csak az ikon látszik (a név sr-only), mint a dátumváltónál. Vendégnél
 * (előnézet) nincs menü.
 */
function UserMenu({ className }: { className?: string }) {
    // A típus szerint mindig van felhasználó, de az előnézet vendégként renderel.
    const user: User | null = usePage().props.auth.user;

    if (!user) {
        return null;
    }

    const item = 'min-h-12 gap-3 px-3 text-base';

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                {/* Sortörést csak 48 px alatt okoz; szűk helyen a név rövidül (basis-0, legfeljebb a tartalma). */}
                <Button
                    variant="onBar"
                    className={cn(
                        'max-w-fit min-w-12 grow basis-0 max-xl:has-[>svg]:px-3',
                        className,
                    )}
                >
                    <UserRound aria-hidden="true" />
                    <span className="min-w-0 truncate max-xl:sr-only">
                        {user.name}
                    </span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="min-w-60 rounded-lg border-2 border-ink p-1 shadow-none"
            >
                <DropdownMenuLabel className="px-3 py-2">
                    <span className="block truncate text-base font-semibold">
                        {user.name}
                    </span>
                    <span className="block truncate text-sm font-normal text-mute">
                        {user.email}
                    </span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator className="bg-line" />
                <DropdownMenuItem asChild className={item}>
                    <Link href={editProfile()}>
                        <Settings aria-hidden="true" />
                        Beállítások
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild className={item}>
                    <Link
                        href={logout()}
                        as="button"
                        className="w-full"
                        onClick={() => router.flushAll()}
                    >
                        <LogOut aria-hidden="true" />
                        Kijelentkezés
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** A mélytürkiz személyzeti sáv (StaffLayout és AdminLayout közös felső sávja). */
export function StaffBar({
    title,
    dateSwitcher,
    chip,
    adminLink = false,
}: StaffBarProps & {
    /** Admin link a menü előtt (csak a StaffLayout-ban; az admin oldalakon a fülsor visz vissza). */
    adminLink?: boolean;
}) {
    const { auth, clinic } = usePage().props;
    const showAdminLink = adminLink && auth.canViewAdmin;

    return (
        <header className="bg-teal text-white">
            <div
                className={cn(
                    'flex min-h-16 flex-wrap items-center gap-x-4 gap-y-2 px-5 py-2',
                    FRAME,
                )}
            >
                {/* 1280 px alatt csak a kereszt marad, hogy a sáv 1024 px-en is egy sorban férjen el. A logó a napi nézetre visz. */}
                <Link
                    href={day.url()}
                    aria-label={`${clinic.shortName} – Napi nézet`}
                    className="-mx-2 inline-flex min-h-12 items-center rounded-lg px-2 outline-none hover:bg-white/10 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-white focus-visible:outline-solid"
                >
                    <Logo on="teal" compactBelowXl className="text-lg" />
                </Link>
                {/* A cím előtt: a napról napra változó szélességű cím így nem tolja el a léptető nyilakat. */}
                {dateSwitcher && (
                    <div className="flex flex-wrap items-center gap-2">
                        {dateSwitcher}
                    </div>
                )}
                {/* Szűk helyen (768 px) a cím törik két sorba, nem a sáv: a menü így nem csúszik új sorba. */}
                <h1 className="max-w-fit min-w-40 grow basis-0 text-lg leading-tight font-bold xl:text-xl">
                    {title}
                </h1>
                {chip && (
                    <div className="ml-auto">
                        {typeof chip === 'string' ? (
                            <BarChip>{chip}</BarChip>
                        ) : (
                            chip
                        )}
                    </div>
                )}
                {showAdminLink && (
                    <Button
                        asChild
                        variant="onBar"
                        className={cn(
                            'max-xl:has-[>svg]:px-3',
                            !chip && 'ml-auto',
                        )}
                    >
                        <Link href={overview()}>
                            <LayoutDashboard aria-hidden="true" />
                            <span className="max-xl:sr-only">Admin</span>
                        </Link>
                    </Button>
                )}
                <UserMenu
                    className={chip || showAdminLink ? undefined : 'ml-auto'}
                />
            </div>
        </header>
    );
}

export function SkipLink() {
    return (
        <a
            href="#tartalom"
            className="sr-only z-50 font-semibold text-ink focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3"
        >
            Ugrás a tartalomra
        </a>
    );
}

/** Munkatársi keret: mélytürkiz sáv (logó, cím, dátumváltó, chip), alatta a tartalom. */
export default function StaffLayout({
    title,
    documentTitle,
    dateSwitcher,
    chip,
    connection = 'online',
    className,
    children,
}: StaffLayoutProps) {
    return (
        <div className="flex min-h-dvh flex-col bg-background">
            <Head title={documentTitle ?? title} />
            <SkipLink />
            <StaffBar
                title={title}
                dateSwitcher={dateSwitcher}
                chip={chip}
                adminLink
            />
            <ConnectionState status={connection} />
            <main id="tartalom" className={cn('flex-1', FRAME, className)}>
                {children}
            </main>
        </div>
    );
}
