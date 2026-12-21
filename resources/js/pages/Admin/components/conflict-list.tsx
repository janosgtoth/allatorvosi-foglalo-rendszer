import { Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Pill, StatusBadge } from '@/components/foglalo/status-badge';
import { Button } from '@/components/ui/button';
import { formatDay, formatTimeRange } from '@/lib/format';
import { show as showAppointment } from '@/routes/staff/appointments';
import type { ScheduleConflict } from '@/types/foglalo';

/**
 * A mentést megakasztó meglévő vizitek (beosztás, szolgáltatásmenü). Gazdi- és kisállatadat nélkül:
 * idő, pillanatképnév, munkatárs, állapot, ok és a vizit megnyitása.
 */
export function ConflictList({
    conflicts,
    staffName,
    description,
    editAction,
}: {
    conflicts: ScheduleConflict[];
    staffName: (id: number) => string;
    description: ReactNode;
    /** Soronkénti gomb a hibás bejegyzés javításához (pl. a beosztás szerkesztőjében). */
    editAction?: { label: string; onClick: () => void };
}) {
    return (
        <div
            role="region"
            aria-labelledby="utkozes-cim"
            className="mb-6 rounded-lg border-2 border-ink p-5"
        >
            <div className="flex flex-wrap items-center gap-3">
                <TriangleAlert
                    aria-hidden="true"
                    className="size-6 shrink-0 text-urgent-ink"
                />
                <h3 id="utkozes-cim" className="text-lg font-extrabold">
                    Ütközés: {conflicts.length} vizit
                </h3>
                <Pill tone="error">Rendezetlen</Pill>
            </div>
            <p className="mt-2 max-w-[75ch] text-[15px] text-mute">
                {description}
            </p>
            <ul className="mt-4 border-t border-line">
                {conflicts.map((conflict) => (
                    <li
                        key={conflict.appointmentId}
                        className="flex flex-wrap items-center gap-x-5 gap-y-2 border-b border-line py-3"
                    >
                        <span className="font-mono font-medium">
                            {formatTimeRange(
                                conflict.startsAt,
                                conflict.endsAt,
                            )}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="font-semibold">
                                {conflict.serviceName}
                            </span>{' '}
                            · {staffName(conflict.staffId)} ·{' '}
                            {formatDay(conflict.startsAt)}
                            <span className="block text-sm text-mute">
                                {conflict.reason}
                            </span>
                        </span>
                        <StatusBadge status={conflict.status} />
                        <Button variant="outline" asChild>
                            <Link href={showAppointment.url(conflict.publicId)}>
                                Vizit megnyitása
                            </Link>
                        </Button>
                        {editAction && (
                            <Button
                                variant="outline"
                                onClick={editAction.onClick}
                            >
                                {editAction.label}
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}
