import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ConnectionState } from '@/components/foglalo/connection-state';
import { FRAME, SkipLink, StaffBar } from '@/layouts/staff-layout';
import type { StaffLayoutProps } from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';

export type AdminNavItem = {
    label: string;
    href: string;
    /** Az aktuális oldal (aria-current="page"). */
    current?: boolean;
};

export type AdminLayoutProps = StaffLayoutProps & {
    /** Admin-navigáció a sáv alatt, sorrendben (pl. Össznézet, Szolgáltatások, Beosztás …). */
    nav: AdminNavItem[];
    /** Jobbra igazított elem a navigációs sorban (pl. „Új foglalás” gomb). */
    navAction?: ReactNode;
};

/**
 * Admin-keret: ugyanaz a mélytürkiz sáv, alatta vízszintes fül-navigáció (nincs oldalsáv).
 * Keskeny kijelzőn a navigáció vízszintesen görgethető. A tartalomnak alap belső margója van.
 */
export default function AdminLayout({
    title,
    documentTitle,
    dateSwitcher,
    chip,
    connection = 'online',
    nav,
    navAction,
    className,
    children,
}: AdminLayoutProps) {
    return (
        <div className="flex min-h-dvh flex-col bg-background">
            <Head title={documentTitle ?? title} />
            <SkipLink />
            <StaffBar title={title} dateSwitcher={dateSwitcher} chip={chip} />
            <div className="border-b border-line bg-background">
                <div className={cn('flex items-center gap-4 px-5', FRAME)}>
                    <nav aria-label="Admin" className="-mb-px overflow-x-auto">
                        <ul className="flex">
                            {nav.map((item) => (
                                <li key={item.href}>
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            item.current ? 'page' : undefined
                                        }
                                        className={cn(
                                            'flex min-h-12 items-center border-b-[3px] px-4 text-[15px] whitespace-nowrap',
                                            item.current
                                                ? 'border-teal font-semibold text-ink'
                                                : 'border-transparent text-mute hover:border-line hover:text-ink',
                                        )}
                                    >
                                        {item.label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </nav>
                    {navAction && (
                        <div className="ml-auto py-2">{navAction}</div>
                    )}
                </div>
            </div>
            <ConnectionState status={connection} />
            <main
                id="tartalom"
                className={cn('flex-1 px-5 py-6', FRAME, className)}
            >
                {children}
            </main>
        </div>
    );
}
