import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { UrgentNotice } from '@/components/foglalo/urgent-notice';
import PublicLayout from '@/layouts/public-layout';

/**
 * A QR-os érkezés kerete (ADR-0001): a gazdi-fejléc alatt mindkét úton látszik a sürgős
 * felirat, utána a keskeny mobiloszlop.
 */
export function QrLayout({
    title,
    backHref,
    children,
}: {
    /** A böngészőfül címe. */
    title: string;
    /** Vissza a QR-belépőre (a két választáshoz). */
    backHref?: string;
    children: ReactNode;
}) {
    return (
        <PublicLayout
            title={title}
            back={
                backHref
                    ? { href: backHref, label: 'Vissza a választáshoz' }
                    : undefined
            }
            className="max-w-none px-0 py-0"
        >
            <UrgentNotice className="justify-start px-5 text-left" />
            <div className="mx-auto max-w-xl px-5 pt-6 pb-10">{children}</div>
        </PublicLayout>
    );
}

/**
 * A képernyő címe. Betöltéskor fókuszt kap, így beküldés után a képernyőolvasó az új
 * állapotot (pl. „Még korai jelezni az érkezést”) olvassa fel.
 */
export function QrTitle({ children }: { children: ReactNode }) {
    const ref = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        ref.current?.focus({ preventScroll: true });
    }, []);

    return (
        <h1
            ref={ref}
            tabIndex={-1}
            className="text-[1.75rem] leading-tight font-extrabold text-balance outline-none"
        >
            {children}
        </h1>
    );
}
