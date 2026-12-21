import { Printer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { Logo } from '@/components/foglalo/logo';
import { UrgentNotice } from '@/components/foglalo/urgent-notice';
import { Button } from '@/components/ui/button';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { Section } from '@/components/foglalo/section';
import type { ClinicInfo } from '@/types/foglalo';

export type StickerProps = {
    clinic: ClinicInfo;
    /** A QR-kód szerveroldali SVG-je (bacon/bacon-qr-code); a `targetUrl`-t kódolja. */
    qrSvg: string;
    /** A nyilvános érkezési oldal címe; a matricán szövegként is szerepel. */
    targetUrl: string;
};

type StickerFormat = 'a5' | 'a4';

const FORMATS: StickerFormat[] = ['a5', 'a4'];

/**
 * Admin › Eszközök › Ajtómatrica (ADR-0001): egy közös QR-matrica a bejárati ajtóra.
 * A képernyőn a tényleges méretű előnézet látszik; nyomtatáskor csak a matrica kerül a lapra.
 */
export default function Sticker({ clinic, qrSvg, targetUrl }: StickerProps) {
    const [format, setFormat] = useState<StickerFormat>('a5');
    // A nyomtatott példány a #app mellé kerül, így nyomtatáskor az egész admin-keret elrejthető.
    const [printRoot, setPrintRoot] = useState<HTMLElement | null>(null);

    useEffect(() => setPrintRoot(document.body), []);

    const sheet = (
        <StickerSheet
            format={format}
            clinic={clinic}
            qrSvg={qrSvg}
            targetUrl={targetUrl}
        />
    );

    return (
        <AdminPage
            screen="devices"
            title="Ajtómatrica"
            className="flex flex-col gap-8"
        >
            <style>{`@page { size: ${format.toUpperCase()} portrait; margin: 0; } @media print { body > :not(.qr-sticker-print) { display: none !important; } }`}</style>

            <Section
                id="matrica"
                title="QR-matrica a bejárati ajtóra"
                description="A gazdi ezzel a saját telefonján jelzi az érkezését, vagy időpont nélkül behívókódot kér. Nyomtassa ki színesen, 100%-os méretben (ne „oldalhoz igazítva”), és ragassa az ajtóra szemmagasságba."
                actions={
                    <>
                        <div
                            role="group"
                            aria-label="Papírméret"
                            className="flex gap-2"
                        >
                            {FORMATS.map((item) => (
                                <Button
                                    key={item}
                                    variant={
                                        format === item ? 'ink' : 'outline'
                                    }
                                    aria-pressed={format === item}
                                    onClick={() => setFormat(item)}
                                    className="min-w-16"
                                >
                                    {item.toUpperCase()}
                                </Button>
                            ))}
                        </div>
                        <Button onClick={() => window.print()}>
                            <Printer aria-hidden="true" />
                            Nyomtatás
                        </Button>
                    </>
                }
            >
                <p className="text-[15px]">
                    A QR-kód címe:{' '}
                    <span className="font-mono font-medium break-all">
                        {targetUrl}
                    </span>
                </p>
                <div className="mt-5 overflow-x-auto rounded-lg bg-ground p-6 lg:p-10">
                    <div className="mx-auto w-fit shadow-[0_24px_48px_-20px_rgba(16,40,42,0.35)]">
                        {sheet}
                    </div>
                </div>
            </Section>

            {printRoot &&
                createPortal(
                    <div className="qr-sticker-print hidden print:block">
                        {sheet}
                    </div>,
                    printRoot,
                )}
        </AdminPage>
    );
}

/**
 * A matrica egy lapon. A5-re méretezve (148 × 210 mm); az A4 ugyanez √2-szeres
 * nagyításban (zoom), így a két méret arányai és tördelése azonos.
 */
function StickerSheet({
    format,
    clinic,
    qrSvg,
    targetUrl,
}: StickerProps & { format: StickerFormat }) {
    return (
        <div
            className="flex h-[210mm] w-[148mm] flex-col overflow-hidden bg-turquoise text-ink [print-color-adjust:exact]"
            style={format === 'a4' ? { zoom: Math.SQRT2 } : undefined}
        >
            <div className="flex flex-1 flex-col px-10 pt-9">
                <Logo variant="full" className="w-52" />
                <p className="mt-7 text-[3.5rem] leading-[0.95] font-extrabold">
                    Megérkezett?
                    <br />
                    Olvassa be!
                </p>

                <div className="ticket-stub mt-7 flex items-center gap-4 p-4 [--stub-notch:12px]">
                    <img
                        src={`data:image/svg+xml;utf8,${encodeURIComponent(qrSvg)}`}
                        alt={`QR-kód: ${targetUrl}`}
                        className="size-56 shrink-0"
                    />
                    <span
                        aria-hidden="true"
                        className="-my-4 self-stretch border-l-2 border-dashed border-ink"
                    />
                    <ol className="flex flex-col gap-4 text-[1.0625rem] leading-snug font-semibold">
                        <Step number={1}>
                            Olvassa be a kódot a telefonja kamerájával.
                        </Step>
                        <Step number={2}>
                            {
                                'Válassza ki: „Van\u00a0időpontom” vagy „Nincs\u00a0időpontom”.'
                            }
                        </Step>
                    </ol>
                </div>

                <p className="mt-6 text-lg font-semibold">
                    Kérdése van? Hívjon:{' '}
                    <span className="whitespace-nowrap">{clinic.phone}</span>
                </p>
                <p className="mt-1">
                    Vagy nyissa meg:{' '}
                    <span className="font-mono font-medium">
                        {targetUrl.replace(/^https?:\/\//, '')}
                    </span>
                </p>
            </div>

            <UrgentNotice className="justify-start px-10 py-5 text-left text-2xl" />
        </div>
    );
}

function Step({ number, children }: { number: number; children: string }) {
    return (
        <li className="flex gap-2.5">
            <span className="font-mono text-2xl leading-none font-extrabold">
                {number}
            </span>
            <span>{children}</span>
        </li>
    );
}
