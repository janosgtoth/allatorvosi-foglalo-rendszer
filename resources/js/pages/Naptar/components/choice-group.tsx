import { useId } from 'react';
import type { ReactNode } from 'react';
import { FieldError } from '@/components/foglalo/field';
import { cn } from '@/lib/utils';

type ChoiceGroupProps<T extends string> = {
    legend: ReactNode;
    name: string;
    options: { value: T; label: string }[];
    value: T | null;
    onChange: (value: T) => void;
    error?: string | null;
    /** A cellák rácsa, pl. `grid-cols-4`; alapból sortörő sor. */
    layout?: string;
    /** Fix cellás mono felirat (időpontokhoz). */
    mono?: boolean;
};

/**
 * Egész cellás választó (rádiógomb-csoport): legalább 48 px-es cellák, a kijelölt cella
 * mélytürkiz kitöltésű. Nyilakkal is kezelhető, mert natív rádiógombokra épül.
 */
export function ChoiceGroup<T extends string>({
    legend,
    name,
    options,
    value,
    onChange,
    error,
    layout = 'flex flex-wrap',
    mono = false,
}: ChoiceGroupProps<T>) {
    const errorId = useId();

    return (
        <fieldset
            aria-describedby={error ? `${errorId}-hiba` : undefined}
            className="flex flex-col gap-2"
        >
            <legend className="mb-2 text-base font-semibold">{legend}</legend>
            <div className={cn('gap-2', layout)}>
                {options.map((option) => (
                    <label
                        key={option.value}
                        className={cn(
                            'inline-flex min-h-12 min-w-12 cursor-pointer items-center justify-center rounded-md border px-4 text-base font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink',
                            option.value === value
                                ? 'border-teal bg-teal text-white'
                                : 'border-input bg-background text-ink hover:bg-ground',
                            mono && 'px-2 font-mono font-medium',
                        )}
                    >
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={option.value === value}
                            onChange={() => onChange(option.value)}
                            className="sr-only"
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            <FieldError id={errorId} error={error} />
        </fieldset>
    );
}
