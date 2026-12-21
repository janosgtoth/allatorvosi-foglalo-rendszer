import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type DeviceLayoutProps = {
    /** A böngészőfül címe, pl. „Sorszámkiadó” vagy „Behívókijelző”. */
    title: string;
    /** A képernyő aljára rögzített sáv, pl. `<UrgentNotice />` vagy `<ConnectionState />`. */
    footer?: ReactNode;
    /** A tartalom (main) osztályai; a main oszlopos flex, kitölti a képernyőt. */
    className?: string;
    children: ReactNode;
};

/**
 * Közös tablet-keret (sorszámkiadó, kijelző): teljes képernyős türkiz mező tinta szöveggel.
 * Nincs navigáció, logó-link és személyzeti fiók. Türkiz alapon csak tinta szöveg AA (6,79:1).
 */
export default function DeviceLayout({
    title,
    footer,
    className,
    children,
}: DeviceLayoutProps) {
    return (
        <div className="flex h-dvh flex-col overflow-hidden bg-turquoise text-ink">
            <Head title={title} />
            <main className={cn('flex min-h-0 flex-1 flex-col', className)}>
                {children}
            </main>
            {footer}
        </div>
    );
}
