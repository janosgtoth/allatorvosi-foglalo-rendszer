import { Check } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Nagy, egész felületén érinthető rádiógomb (natív input, így billentyűzettel is megy). */
export function ChoiceRadio({
    name,
    checked,
    onChange,
    invalid,
    describedBy,
    children,
}: {
    name: string;
    checked: boolean;
    onChange: () => void;
    invalid: boolean;
    describedBy?: string;
    children: ReactNode;
}) {
    return (
        <label className="relative block">
            <input
                type="radio"
                name={name}
                checked={checked}
                onChange={onChange}
                aria-invalid={invalid || undefined}
                aria-describedby={describedBy}
                className="peer sr-only"
            />
            <span
                className={cn(
                    'flex min-h-14 cursor-pointer items-center justify-center gap-2 rounded-lg border-2 px-3 text-center text-lg font-semibold transition-colors peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ink',
                    checked
                        ? 'border-ink bg-ink text-white'
                        : 'border-ink bg-white text-ink hover:bg-paper',
                    invalid && !checked && 'border-urgent-ink',
                )}
            >
                {checked && (
                    <Check
                        aria-hidden="true"
                        className="size-5 shrink-0"
                        strokeWidth={3}
                    />
                )}
                {children}
            </span>
        </label>
    );
}
