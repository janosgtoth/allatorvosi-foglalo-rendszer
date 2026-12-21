import {
    displayActive,
    displayIdle,
    displayNoDestination,
} from '@/demo/waiting-room';
import Display from '@/pages/Kijelzo/Display';
import type { DisplayProps } from '@/pages/Kijelzo/Display';
import { pairDemoDevice } from '@/pages/Sorszam/Preview';

/** Előnézeti változatok (routes/preview/kijelzo.php), kitalált demóadattal. */
const variants = {
    aktiv: { state: displayActive, connection: 'online' },
    ures: { state: displayIdle, connection: 'online' },
    'celallomas-nelkul': { state: displayNoDestination, connection: 'online' },
    ujracsatlakozas: { state: displayActive, connection: 'reconnecting' },
    kapcsolathiba: { state: displayActive, connection: 'offline' },
    // Párosítás után a kijelző üres állapotban indul.
    'nem-parositott': {
        state: displayIdle,
        connection: 'online',
        paired: false,
    },
    'parositas-hiba': {
        state: displayIdle,
        connection: 'online',
        paired: false,
        failedPairingCode: 'H4N7-CK3R',
    },
} satisfies Record<string, DisplayProps>;

export default function KijelzoPreview({
    variant,
}: {
    variant: keyof typeof variants;
}) {
    return <Display {...variants[variant]} pair={pairDemoDevice} />;
}
