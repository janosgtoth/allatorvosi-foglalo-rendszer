import { useRef } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { cn } from '@/lib/utils';

export const tabId = (id: string, value: string) => `${id}-ful-${value}`;
export const panelId = (id: string, value: string) => `${id}-panel-${value}`;

/**
 * Fülsor (WAI-ARIA tabs): nyilakkal, Home/End-del váltható, csak a kijelölt fül fókuszálható.
 * A panelt a hívó rendereli `role="tabpanel"`, `id={panelId(id, value)}` és
 * `aria-labelledby={tabId(id, value)}` attribútumokkal.
 */
export function Tabs<T extends string>({
    id,
    label,
    value,
    onChange,
    items,
    className,
}: {
    id: string;
    /** A fülsor neve képernyőolvasónak, pl. „Nézet”. */
    label: string;
    value: T;
    onChange: (value: T) => void;
    items: { value: T; label: ReactNode }[];
    className?: string;
}) {
    const buttons = useRef<(HTMLButtonElement | null)[]>([]);

    function onKeyDown(event: KeyboardEvent, index: number) {
        const last = items.length - 1;
        const target =
            event.key === 'ArrowRight'
                ? index === last
                    ? 0
                    : index + 1
                : event.key === 'ArrowLeft'
                  ? index === 0
                      ? last
                      : index - 1
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? last
                      : null;

        if (target === null) {
            return;
        }

        event.preventDefault();
        onChange(items[target].value);
        buttons.current[target]?.focus();
    }

    return (
        <div
            role="tablist"
            aria-label={label}
            className={cn(
                'inline-flex rounded-lg border-2 border-ink bg-white',
                className,
            )}
        >
            {items.map((item, index) => {
                const selected = item.value === value;

                return (
                    <button
                        key={item.value}
                        ref={(element) => {
                            buttons.current[index] = element;
                        }}
                        type="button"
                        role="tab"
                        id={tabId(id, item.value)}
                        aria-selected={selected}
                        aria-controls={panelId(id, item.value)}
                        tabIndex={selected ? 0 : -1}
                        onClick={() => onChange(item.value)}
                        onKeyDown={(event) => onKeyDown(event, index)}
                        className={cn(
                            'inline-flex min-h-12 items-center rounded-[5px] px-5 text-[15px] font-semibold whitespace-nowrap',
                            selected
                                ? 'bg-ink text-white'
                                : 'text-ink hover:bg-ground',
                        )}
                    >
                        {item.label}
                    </button>
                );
            })}
        </div>
    );
}
