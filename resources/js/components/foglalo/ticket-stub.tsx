import type { ReactNode } from 'react';
import { CallCode } from '@/components/foglalo/call-code';
import { cn } from '@/lib/utils';

export type TicketStubSize = 'sm' | 'md' | 'lg' | 'xl';

export type TicketStubProps = {
    /** Négykarakteres behívókód. */
    code: string;
    /** sm: várólista · md: lista, összesítő · lg: gazdi visszaigazolás · xl: sorszámkiadó. */
    size?: TicketStubSize;
    /** Felirat a kód fölött, pl. „Behívókód”. */
    label?: string;
    /** Info-oldal a tépővonal után (pl. „Előjegyzés 16:00 · vár 6 perce”). Nélküle nincs tépővonal. */
    children?: ReactNode;
    className?: string;
};

const sizes: Record<
    TicketStubSize,
    { root: string; code: string; label: string; tear: string; info: string }
> = {
    sm: {
        root: '[--stub-notch:6px] gap-3 px-3.5 py-2.5',
        code: 'text-2xl',
        label: 'text-[11px]',
        tear: '-my-2.5',
        info: 'text-[13px] leading-snug',
    },
    md: {
        root: '[--stub-notch:8px] gap-4 px-5 py-3.5',
        code: 'text-4xl',
        label: 'text-xs',
        tear: '-my-3.5',
        info: 'text-sm leading-snug',
    },
    lg: {
        root: '[--stub-notch:10px] gap-5 px-6 py-5',
        code: 'text-[3.625rem]',
        label: 'text-xs',
        tear: '-my-5',
        info: 'text-[15px] leading-snug',
    },
    xl: {
        root: '[--stub-notch:16px] gap-5 px-6 py-6 sm:gap-8 sm:px-10 sm:py-8',
        code: 'text-[clamp(3.5rem,15vmin,9rem)]',
        label: 'text-lg',
        tear: '-my-6 sm:-my-8',
        info: 'text-xl leading-snug',
    },
};

/**
 * A rendszer jele: hőpapír jegycsonk 2 px tintakerettel, két oldalt félköríves bevágással
 * és szaggatott tépővonallal. A bevágáson át az alatta lévő felület látszik.
 * Nem fókuszálható; kattintható csonkhoz tedd gombba vagy linkbe.
 */
export function TicketStub({
    code,
    size = 'md',
    label,
    children,
    className,
}: TicketStubProps) {
    const s = sizes[size];

    return (
        <div
            className={cn(
                'ticket-stub inline-flex items-center',
                s.root,
                className,
            )}
        >
            <div className="flex flex-col gap-1.5">
                {label && (
                    <span
                        className={cn(
                            'font-semibold tracking-[0.08em] text-muted-foreground uppercase',
                            s.label,
                        )}
                    >
                        {label}
                    </span>
                )}
                <CallCode code={code} className={s.code} />
            </div>
            {children && (
                <>
                    <span
                        aria-hidden="true"
                        className={cn(
                            'self-stretch border-l-2 border-dashed border-ink',
                            s.tear,
                        )}
                    />
                    <div className={cn('min-w-0', s.info)}>{children}</div>
                </>
            )}
        </div>
    );
}
