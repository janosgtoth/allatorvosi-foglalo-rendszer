import { DEMO_PAIRING_CODE, kioskStates } from '@/demo/waiting-room';
import { normalizePairingCode } from '@/components/foglalo/device-pairing';
import Kiosk from '@/pages/Sorszam/Kiosk';
import type { ClinicInfo, KioskState, PairingResult } from '@/types/foglalo';

/** A routes/preview/sorszam.php változatai; a „pairing-failed” a hibás vagy lejárt párosítókód. */
export type KioskPreviewVariant = KioskState['kind'] | 'pairing-failed';

/** Szimulált kódkérés: 1,5 másodperc után a demó kódja (a valódi kódot a szerver adja). */
function requestDemoCode(): Promise<KioskState> {
    return new Promise((resolve) => {
        window.setTimeout(() => resolve(kioskStates.issued), 1500);
    });
}

/** Szimulált párosítás: 1 másodperc után csak a demó párosítókódja sikeres. */
export function pairDemoDevice(code: string): Promise<PairingResult> {
    return new Promise((resolve) => {
        window.setTimeout(
            () =>
                resolve(
                    code === normalizePairingCode(DEMO_PAIRING_CODE)
                        ? 'paired'
                        : 'invalid',
                ),
            1000,
        );
    });
}

/** Előnézet: a sorszámkiadó egy állapota demóadattal, kattintható kódkéréssel és párosítással. */
export default function SorszamPreview({
    variant,
    clinic,
}: {
    variant: KioskPreviewVariant;
    clinic: ClinicInfo;
}) {
    const failed = variant === 'pairing-failed';

    return (
        <Kiosk
            clinic={clinic}
            state={failed ? kioskStates.unpaired : kioskStates[variant]}
            requestCode={requestDemoCode}
            pair={pairDemoDevice}
            fetchState={null}
            failedPairingCode={failed ? 'H4N7-CK3R' : undefined}
        />
    );
}
