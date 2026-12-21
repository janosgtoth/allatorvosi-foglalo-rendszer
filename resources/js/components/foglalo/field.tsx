import { CircleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** A mezőhöz tartozó súgó és hiba azonosítói az `aria-describedby`-hoz. */
export function describedBy(
    id: string,
    hint?: ReactNode,
    error?: string | null,
): string | undefined {
    return (
        [hint ? `${id}-sugo` : null, error ? `${id}-hiba` : null]
            .filter(Boolean)
            .join(' ') || undefined
    );
}

/** Magyar hibaüzenet ikonnal; azonosítója `${id}-hiba`. A betűméretet a `className` adja (alap: 14 px). */
export function FieldError({
    id,
    error,
    className,
}: {
    id: string;
    error?: string | null;
    className?: string;
}) {
    if (!error) {
        return null;
    }

    return (
        <p
            id={`${id}-hiba`}
            className={cn(
                'flex items-start gap-1.5 text-sm font-semibold text-urgent-ink',
                className,
            )}
        >
            <CircleAlert
                aria-hidden="true"
                className="mt-[0.1em] size-[1.15em] shrink-0"
            />
            {error}
        </p>
    );
}

/** Címke, vezérlő, súgó és magyar hibaüzenet egy oszlopban. A vezérlő `id`-ja egyezzen az `id`-val. */
export function Field({
    id,
    label,
    hint,
    error,
    className,
    children,
}: {
    id: string;
    label: ReactNode;
    hint?: ReactNode;
    error?: string | null;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('flex flex-col gap-1.5', className)}>
            <label htmlFor={id} className="text-[15px] font-semibold">
                {label}
            </label>
            {children}
            {hint && (
                <p id={`${id}-sugo`} className="text-sm text-mute">
                    {hint}
                </p>
            )}
            <FieldError id={id} error={error} />
        </div>
    );
}

export type Choice<T extends string> = {
    value: T;
    label: string;
    hint?: string;
};

/** Rádiógomb-csoport: minden választás egy legalább 48 px magas, kattintható sor. */
export function ChoiceGroup<T extends string>({
    name,
    legend,
    value,
    onChange,
    choices,
    inline = false,
    className,
}: {
    name: string;
    legend: string;
    value: T;
    onChange: (value: T) => void;
    choices: Choice<T>[];
    /** Egymás mellett (rövid, súgó nélküli választásoknál). */
    inline?: boolean;
    className?: string;
}) {
    return (
        <fieldset className={cn('flex flex-col gap-1.5', className)}>
            <legend className="mb-1.5 text-[15px] font-semibold">
                {legend}
            </legend>
            <div
                className={cn(
                    'grid gap-2',
                    inline && 'grid-flow-col justify-start',
                )}
            >
                {choices.map((choice) => (
                    <label
                        key={choice.value}
                        className="flex min-h-12 cursor-pointer items-start gap-3 rounded-lg border border-mute bg-white px-3 py-2.5 hover:bg-ground has-[:checked]:border-ink has-[:checked]:shadow-[inset_0_0_0_1px_var(--color-ink)]"
                    >
                        <input
                            type="radio"
                            name={name}
                            value={choice.value}
                            checked={value === choice.value}
                            onChange={() => onChange(choice.value)}
                            className="mt-0.5 size-5 shrink-0 accent-teal"
                        />
                        <span className="flex flex-col gap-0.5">
                            <span className="text-[15px] font-semibold">
                                {choice.label}
                            </span>
                            {choice.hint && (
                                <span className="text-sm text-mute">
                                    {choice.hint}
                                </span>
                            )}
                        </span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
