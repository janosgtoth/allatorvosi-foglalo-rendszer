import { RefreshCw, ServerOff } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { ConnectionStatus } from '@/types/foglalo';

const copy: Record<
    Exclude<ConnectionStatus, 'online'>,
    { title: string; detail: string }
> = {
    reconnecting: {
        title: 'Újracsatlakozás…',
        detail: 'Frissítés 5 másodpercenként.',
    },
    offline: {
        title: 'Nincs kapcsolat a szerverrel',
        detail: 'Az adatok rejtve maradnak, amíg a kapcsolat helyre nem áll.',
    },
};

export type ConnectionStateProps = {
    /** online: nem látszik semmi · reconnecting: élő csatorna kiesett, lekérdezés megy · offline: a szerver nem érhető el. */
    status: ConnectionStatus;
    /** A második sor felülírása (pl. a kijelzőn rövidebb szöveg); null: nincs második sor. */
    detail?: string | null;
    className?: string;
};

/**
 * Kapcsolatjelző sáv. Az élő régió mindig a lapon van, így a képernyőolvasó a változást
 * is bejelenti. Offline állapotban a felületnek az elavult kódokat is el kell rejtenie.
 */
export function ConnectionState({
    status,
    detail,
    className,
}: ConnectionStateProps) {
    const text = status === 'online' ? null : copy[status];
    const Icon = status === 'offline' ? ServerOff : RefreshCw;
    const secondLine = detail === undefined ? text?.detail : detail;

    return (
        <div role="status" aria-live="polite">
            {text && (
                <div
                    className={cn(
                        'flex items-center gap-3 px-5 py-3 text-base',
                        status === 'offline'
                            ? 'bg-ink text-white'
                            : 'border-y border-line bg-ground text-ink',
                        className,
                    )}
                >
                    <Icon
                        aria-hidden="true"
                        className="size-[1.25em] shrink-0"
                        strokeWidth={2.25}
                    />
                    <p className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
                        <span className="font-bold">{text.title}</span>
                        {secondLine && <span>{secondLine}</span>}
                    </p>
                </div>
            )}
        </div>
    );
}
