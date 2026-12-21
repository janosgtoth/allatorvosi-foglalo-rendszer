import { TriangleAlert } from 'lucide-react';
import { cn } from '@/lib/utils';

export const URGENT_NOTICE_TEXT =
    'Sürgős esetben azonnal szóljon a személyzetnek!';

/**
 * Kötelező felirat a sorszámkiadó mindkét képernyőjén. Sürgős-piros sáv fehér,
 * legalább 20 px-es extrafélkövér szöveggel (nagy szöveg: 4,44:1 ≥ 3:1).
 * Ne kisebbítsd a szöveget: kisebb méretben a piros alapon nem AA.
 */
export function UrgentNotice({ className }: { className?: string }) {
    return (
        <p
            className={cn(
                'flex items-center justify-center gap-3 bg-urgent px-6 py-4 text-center text-xl leading-tight font-extrabold text-balance text-white sm:text-2xl',
                className,
            )}
        >
            <TriangleAlert
                aria-hidden="true"
                className="size-[1.25em] shrink-0"
                strokeWidth={2.5}
            />
            {URGENT_NOTICE_TEXT}
        </p>
    );
}
