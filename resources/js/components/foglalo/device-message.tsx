import type { ReactNode, Ref } from 'react';
import { cn } from '@/lib/utils';

export type DeviceMessageProps = {
    /** Nagy, dekoratív ikon (`aria-hidden`, pl. `size-16`). */
    icon: ReactNode;
    title: ReactNode;
    /** A cím fókuszálható (`tabIndex=-1`): képernyőcserénél ide ugrik a fókusz. */
    headingRef?: Ref<HTMLHeadingElement>;
    className?: string;
    children?: ReactNode;
};

/**
 * Teljes képernyős állapotüzenet a közös tableteken (sorszámkiadó, kijelző): ikon, nagy cím,
 * rövid tájékoztatás a türkiz mezőn. Távolról és állva is olvasható méret.
 */
export function DeviceMessage({
    icon,
    title,
    headingRef,
    className,
    children,
}: DeviceMessageProps) {
    return (
        <div
            className={cn(
                'flex max-w-2xl flex-col items-start gap-5',
                className,
            )}
        >
            {icon}
            <h1
                ref={headingRef}
                tabIndex={-1}
                className="text-5xl leading-tight font-extrabold text-balance outline-none"
            >
                {title}
            </h1>
            {children && (
                <div className="flex flex-col gap-3 text-3xl leading-snug text-pretty">
                    {children}
                </div>
            )}
        </div>
    );
}
