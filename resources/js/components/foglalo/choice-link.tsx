import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Egy választás a gazdi lépéseiben: teljes szélességű, 2 px tintakeretes blokk, az egész
 * felülete érinthető. A kezdőoldal nagy belépői a `size="lg"` változatot használják.
 */
export function ChoiceLink({
    href,
    title,
    detail,
    size = 'md',
    className,
}: {
    href: string;
    title: ReactNode;
    detail?: ReactNode;
    size?: 'md' | 'lg';
    className?: string;
}) {
    return (
        <Link
            href={href}
            className={cn(
                'group flex items-center gap-3 rounded-lg border-2 border-ink bg-white text-ink transition-colors hover:bg-paper active:bg-ground',
                size === 'lg' ? 'min-h-24 px-5 py-4' : 'min-h-16 px-4 py-3',
                className,
            )}
        >
            <span className="flex min-w-0 flex-1 flex-col gap-1">
                <span
                    className={cn(
                        'leading-tight font-extrabold text-balance',
                        size === 'lg' ? 'text-[1.375rem]' : 'text-lg',
                    )}
                >
                    {title}
                </span>
                {detail && (
                    <span className="text-[15px] leading-snug text-pretty text-mute">
                        {detail}
                    </span>
                )}
            </span>
            <ChevronRight
                aria-hidden="true"
                className="size-6 shrink-0 transition-transform group-hover:translate-x-0.5"
                strokeWidth={2.5}
            />
        </Link>
    );
}
