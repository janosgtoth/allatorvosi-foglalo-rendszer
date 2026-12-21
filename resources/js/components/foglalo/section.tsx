import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Tartalmi szakasz: 2 px-es tintavonal, cím, opcionális leírás és jobbra igazított műveletek. */
export function Section({
    id,
    title,
    description,
    actions,
    className,
    children,
}: {
    id: string;
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className={cn('border-t-2 border-ink pt-5', className)}
        >
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <div className="min-w-0">
                    <h2 id={id} className="text-xl font-extrabold">
                        {title}
                    </h2>
                    {description && (
                        <p className="mt-1 max-w-[72ch] text-[15px] text-mute">
                            {description}
                        </p>
                    )}
                </div>
                {actions && (
                    <div className="flex flex-wrap items-center gap-3">
                        {actions}
                    </div>
                )}
            </div>
            <div className="mt-5">{children}</div>
        </section>
    );
}
