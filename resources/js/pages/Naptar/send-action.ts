/**
 * A napi nézet műveleteinek elosztója: a vizitágak a POST /vizitek/{public_id}/{muvelet} végpontra
 * mennek, a jegyágak a ticket-actions-be. A szerver dönt, és a választ toastként (flash) adja vissza.
 * A kézi foglalás (POST /nap/foglalasok) ígéretet ad: igaz, ha rögzült; hibánál a párbeszédablak nyitva marad.
 */
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { perform } from '@/routes/staff/appointments';
import { store } from '@/routes/staff/bookings';
import type { StaffAction } from '@/types/foglalo';
import { performTicketAction } from './ticket-actions';

const APPOINTMENT_ACTION_SLUGS = {
    approve: 'elfogadas',
    reject: 'elutasitas',
    cancel: 'lemondas',
    arrive: 'erkeztetes',
    no_show: 'nem-jelent-meg',
    reschedule: 'atfoglalas',
} as const;

export function sendStaffAction(action: StaffAction): void | Promise<boolean> {
    if ('ticketId' in action) {
        performTicketAction(action);

        return;
    }

    if (action.type === 'book') {
        return new Promise((resolve) => {
            router.post(store.url(), action.booking, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => resolve(true),
                onError: (errors) => {
                    const message = Object.values(errors)[0];

                    if (message) {
                        toast.error(message);
                    }

                    resolve(false);
                },
                // Megszakítás vagy hálózati hiba: az ablak nyitva marad (a második resolve hatástalan).
                onFinish: () => resolve(false),
            });
        });
    }

    router.post(
        perform.url({
            appointment: action.publicId,
            action: APPOINTMENT_ACTION_SLUGS[action.type],
        }),
        action.type === 'reschedule'
            ? { startsAt: action.startsAt, staffId: action.staffId }
            : {},
        // Teljes újraolvasás: a művelet a napot, a várólistát és a függő kérelmeket is érinti.
        { preserveScroll: true, preserveState: true },
    );
}
