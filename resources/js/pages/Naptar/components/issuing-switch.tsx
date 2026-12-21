import { router } from '@inertiajs/react';
import { update as updateIssuing } from '@/routes/waiting-room/issuing';
import type { KioskSettings } from '@/types/foglalo';

/** PUT /varoterem/kodkiadas: csak a szünet vált, a tárolt tájékoztató szöveg marad. */
export function saveIssuingOnServer(settings: KioskSettings) {
    router.put(
        updateIssuing.url(),
        { paused: settings.issuingPaused },
        { preserveScroll: true, preserveState: true },
    );
}

/**
 * A sorszámkiadó kézi szüneteltetése a várólista alján (K1). A szöveget az Admin › Eszközök oldalon
 * lehet szerkeszteni; záráskor a tablet ettől függetlenül „Zárva” (K8).
 */
export function IssuingSwitch({
    issuing,
    onChange,
}: {
    issuing: KioskSettings;
    onChange: (settings: KioskSettings) => void;
}) {
    return (
        <div className="flex flex-col gap-0.5 border-t border-line pt-3">
            <label className="flex min-h-12 cursor-pointer items-center gap-3 font-semibold">
                <input
                    type="checkbox"
                    role="switch"
                    checked={issuing.issuingPaused}
                    onChange={(event) =>
                        onChange({
                            ...issuing,
                            issuingPaused: event.target.checked,
                        })
                    }
                    className="size-6 shrink-0 cursor-pointer accent-ink"
                />
                Kódkiadás szüneteltetése
            </label>
            <p role="status" className="text-sm text-mute">
                {issuing.issuingPaused
                    ? 'A kódkiadás szünetel.'
                    : 'A sorszámkiadó kódot ad ki.'}
            </p>
        </div>
    );
}
