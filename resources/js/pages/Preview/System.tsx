import { ChevronLeft, ChevronRight, Phone } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { CallCode } from '@/components/foglalo/call-code';
import { ConnectionState } from '@/components/foglalo/connection-state';
import { Logo } from '@/components/foglalo/logo';
import { Pill, StatusBadge } from '@/components/foglalo/status-badge';
import type { BadgeStatus, PillTone } from '@/components/foglalo/status-badge';
import { TicketStub } from '@/components/foglalo/ticket-stub';
import { UrgentNotice } from '@/components/foglalo/urgent-notice';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { DEMO_DATE, DEMO_NOTICE, demoAt } from '@/demo/clinic';
import { DEMO_STAFF_NOW } from '@/demo/naptar';
import StaffLayout from '@/layouts/staff-layout';
import {
    formatDate,
    formatDay,
    formatDuration,
    formatTime,
    formatTimeRange,
    formatWaiting,
    minutesBetween,
    waitTier,
} from '@/lib/format';
import type { WaitTier } from '@/lib/format';
import { cn } from '@/lib/utils';

// ------------------------------------------------------------ Kontraszt (WCAG 2.2)

function luminance(hex: string): number {
    const channels = [1, 3, 5].map((start) => {
        const value = parseInt(hex.slice(start, start + 2), 16) / 255;

        return value <= 0.04045
            ? value / 12.92
            : ((value + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

function contrast(foreground: string, background: string): number {
    const [light, dark] = [luminance(foreground), luminance(background)].sort(
        (a, b) => b - a,
    );

    return (light + 0.05) / (dark + 0.05);
}

const HEX = {
    turquoise: '#12BAC0',
    teal: '#007E84',
    tealInk: '#006A6F',
    ink: '#1E2124',
    paper: '#F3F6F5',
    ground: '#DDE6E5',
    line: '#C9D3D2',
    mute: '#5B6466',
    urgent: '#EA1E30',
    urgentInk: '#C8102E',
    amberInk: '#8A5A00',
    white: '#FFFFFF',
};

const swatches: {
    name: string;
    token: string;
    hex: string;
    use: string;
    dark?: boolean;
}[] = [
    {
        name: 'Türkiz',
        token: 'turquoise',
        hex: HEX.turquoise,
        use: 'Márkamező: gazdi fejléc, kijelző, sorszámkiadó. Rajta csak tinta szöveg.',
    },
    {
        name: 'Mélytürkiz',
        token: 'teal · primary',
        hex: HEX.teal,
        use: 'Személyzeti sáv, elsődleges gomb fehér szöveggel.',
        dark: true,
    },
    {
        name: 'Mélytürkiz szöveg',
        token: 'teal-ink',
        hex: HEX.tealInk,
        use: 'Türkiz árnyalatú szöveg világos alapon, gomb hover.',
        dark: true,
    },
    {
        name: 'Tinta',
        token: 'ink · foreground',
        hex: HEX.ink,
        use: 'Szöveg, jegycsonk-keret, tintagomb, fókuszkeret.',
        dark: true,
    },
    {
        name: 'Hőpapír',
        token: 'paper · muted',
        hex: HEX.paper,
        use: 'Jegycsonk, csendes panel.',
    },
    {
        name: 'Alap',
        token: 'ground · secondary',
        hex: HEX.ground,
        use: 'Hűvös szürkészöld alap, hover-kitöltés, újracsatlakozás-sáv.',
    },
    {
        name: 'Vonal',
        token: 'line · border',
        hex: HEX.line,
        use: 'Hajszálvonalas sorelválasztó (díszítő, nem vezérlőkeret).',
    },
    {
        name: 'Halvány szöveg',
        token: 'mute · muted-foreground · input',
        hex: HEX.mute,
        use: 'Másodlagos szöveg, lezárt állapotok, mezők kerete.',
        dark: true,
    },
    {
        name: 'Sürgős',
        token: 'urgent',
        hex: HEX.urgent,
        use: 'Sürgős sáv (nagy, félkövér fehér szöveg), jelölés, ikon.',
        dark: true,
    },
    {
        name: 'Sürgős szöveg',
        token: 'urgent-ink · destructive',
        hex: HEX.urgentInk,
        use: 'Hibaszöveg, romboló gomb kitöltése.',
        dark: true,
    },
    {
        name: 'Borostyán szöveg',
        token: 'amber-ink',
        hex: HEX.amberInk,
        use: '„Jóváhagyásra vár” állapot.',
        dark: true,
    },
];

const pairs: {
    text: string;
    on: string;
    fg: string;
    bg: string;
    /** large: legalább 18,66 px félkövér szöveg; border: vezérlőkeret vagy fókuszjel (mindkettő ≥ 3:1). */
    kind?: 'large' | 'border';
}[] = [
    { text: 'Tinta', on: 'fehér', fg: HEX.ink, bg: HEX.white },
    { text: 'Tinta', on: 'hőpapír', fg: HEX.ink, bg: HEX.paper },
    { text: 'Tinta', on: 'alap', fg: HEX.ink, bg: HEX.ground },
    { text: 'Tinta', on: 'türkiz', fg: HEX.ink, bg: HEX.turquoise },
    { text: 'Fehér', on: 'mélytürkiz', fg: HEX.white, bg: HEX.teal },
    { text: 'Mélytürkiz', on: 'fehér (sávchip)', fg: HEX.teal, bg: HEX.white },
    { text: 'Fehér', on: 'tinta', fg: HEX.white, bg: HEX.ink },
    { text: 'Halvány', on: 'fehér', fg: HEX.mute, bg: HEX.white },
    { text: 'Halvány', on: 'hőpapír', fg: HEX.mute, bg: HEX.paper },
    { text: 'Halvány', on: 'alap', fg: HEX.mute, bg: HEX.ground },
    { text: 'Mélytürkiz szöveg', on: 'fehér', fg: HEX.tealInk, bg: HEX.white },
    {
        text: 'Mélytürkiz szöveg',
        on: 'hőpapír',
        fg: HEX.tealInk,
        bg: HEX.paper,
    },
    { text: 'Mélytürkiz szöveg', on: 'alap', fg: HEX.tealInk, bg: HEX.ground },
    { text: 'Borostyán', on: 'fehér', fg: HEX.amberInk, bg: HEX.white },
    { text: 'Borostyán', on: 'hőpapír', fg: HEX.amberInk, bg: HEX.paper },
    { text: 'Borostyán', on: 'alap', fg: HEX.amberInk, bg: HEX.ground },
    { text: 'Sürgős szöveg', on: 'fehér', fg: HEX.urgentInk, bg: HEX.white },
    { text: 'Sürgős szöveg', on: 'hőpapír', fg: HEX.urgentInk, bg: HEX.paper },
    { text: 'Sürgős szöveg', on: 'alap', fg: HEX.urgentInk, bg: HEX.ground },
    {
        text: 'Fehér',
        on: 'sürgős szöveg (romboló gomb)',
        fg: HEX.white,
        bg: HEX.urgentInk,
    },
    {
        text: 'Fehér, ≥ 20 px extrafélkövér',
        on: 'sürgős (sáv)',
        fg: HEX.white,
        bg: HEX.urgent,
        kind: 'large',
    },
    {
        text: 'Halvány keret (mező)',
        on: 'fehér',
        fg: HEX.mute,
        bg: HEX.white,
        kind: 'border',
    },
    {
        text: 'Tinta fókuszkeret',
        on: 'mélytürkiz sáv',
        fg: HEX.ink,
        bg: HEX.teal,
        kind: 'border',
    },
];

/** Tudatosan kerülendő párok: nem érik el az AA-t, ezért a rendszer nem használja őket. */
const avoided: { text: string; on: string; fg: string; bg: string }[] = [
    { text: 'Fehér', on: 'türkiz', fg: HEX.white, bg: HEX.turquoise },
    { text: 'Halvány', on: 'türkiz', fg: HEX.mute, bg: HEX.turquoise },
    {
        text: 'Mélytürkiz (#007E84)',
        on: 'hőpapír',
        fg: HEX.teal,
        bg: HEX.paper,
    },
    { text: 'Mélytürkiz (#007E84)', on: 'alap', fg: HEX.teal, bg: HEX.ground },
    { text: 'Sürgős (#EA1E30)', on: 'fehér', fg: HEX.urgent, bg: HEX.white },
    {
        text: 'Fehér, normál méret',
        on: 'sürgős (#EA1E30)',
        fg: HEX.white,
        bg: HEX.urgent,
    },
];

const appointmentStatuses: BadgeStatus[] = [
    'pending',
    'confirmed',
    'rejected',
    'expired',
    'cancelled',
    'no_show',
    'completed',
];
const ticketStatuses: BadgeStatus[] = [
    'waiting',
    'called',
    'serving',
    'done',
    'void',
];
const pillTones: { tone: PillTone; text: string }[] = [
    { tone: 'neutral', text: 'Belső sáv' },
    { tone: 'muted', text: 'Archivált' },
    { tone: 'pending', text: 'Tervezet' },
    { tone: 'confirmed', text: 'Közzétéve' },
    { tone: 'ink', text: 'Párosítva' },
    { tone: 'teal', text: 'Aktív' },
    { tone: 'error', text: 'Sikertelen' },
];

const TIER_LABELS: Record<WaitTier, string> = {
    short: '0–15 perc',
    medium: '15–30 perc',
    long: '30+ perc',
};

// ------------------------------------------------------------ Elrendezés

function Section({
    id,
    title,
    lead,
    children,
}: {
    id: string;
    title: string;
    lead?: string;
    children: ReactNode;
}) {
    return (
        <section aria-labelledby={id} className="border-t-2 border-ink pt-6">
            <h2 id={id} className="text-2xl font-extrabold">
                {title}
            </h2>
            {lead && (
                <p className="mt-2 max-w-[65ch] text-muted-foreground">
                    {lead}
                </p>
            )}
            <div className="mt-6">{children}</div>
        </section>
    );
}

function Specimen({
    label,
    className,
    children,
}: {
    label: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-2">
            <span className="text-sm font-semibold text-muted-foreground">
                {label}
            </span>
            <div className={cn('flex flex-wrap items-center gap-4', className)}>
                {children}
            </div>
        </div>
    );
}

function Ratio({ value, large }: { value: number; large?: boolean }) {
    const passes = value >= (large ? 3 : 4.5);

    return (
        <>
            <span className="whitespace-nowrap">
                <span className="font-mono font-medium">
                    {value.toFixed(2).replace('.', ',')}:1
                </span>{' '}
                <span
                    className={cn(
                        'font-semibold',
                        passes ? 'text-teal-ink' : 'text-urgent-ink',
                    )}
                >
                    {passes ? 'AA' : 'nem AA'}
                </span>
            </span>
            {large && (
                <span className="text-muted-foreground"> (küszöb 3:1)</span>
            )}
        </>
    );
}

// ------------------------------------------------------------ Oldal

export default function SystemPreview() {
    const [tearKey, setTearKey] = useState(0);
    const waitingExamples = [demoAt('16:00'), demoAt('15:47'), demoAt('15:28')];

    return (
        <StaffLayout
            title="Vizuális rendszer"
            documentTitle="Vizuális rendszer – előnézet"
            dateSwitcher={
                <>
                    <Button variant="onBar" size="icon" aria-label="Előző nap">
                        <ChevronLeft />
                    </Button>
                    <Button variant="onBar">Ma</Button>
                    <Button
                        variant="onBar"
                        size="icon"
                        aria-label="Következő nap"
                    >
                        <ChevronRight />
                    </Button>
                </>
            }
            chip="1 jóváhagyásra vár"
        >
            <div className="mx-auto flex max-w-6xl flex-col gap-16 px-5 py-10 lg:px-8">
                <div className="flex flex-col gap-3">
                    <p className="max-w-[65ch] text-lg">
                        A „Sorszám” irány tokenjei és közös komponensei, minden
                        állapotban. A jel a jegycsonk: ugyanígy néz ki a gazdi
                        visszaigazolásán, a várólistán és a sorszámkiadón.
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {DEMO_NOTICE}
                    </p>
                </div>

                <Section
                    id="szinek"
                    title="Színek"
                    lead="Tailwind-osztály: bg-turquoise, text-teal-ink, border-line … A shadcn-változók (primary, muted, border …) ugyanezekre mutatnak."
                >
                    <ul className="border-t border-line">
                        {swatches.map((swatch) => (
                            <li
                                key={swatch.hex}
                                className="grid grid-cols-[3.5rem_1fr] items-center gap-x-4 gap-y-1 border-b border-line py-3 md:grid-cols-[3.5rem_14rem_7rem_1fr]"
                            >
                                <span
                                    aria-hidden="true"
                                    className="row-span-2 size-14 rounded-lg border border-ink/15 md:row-span-1"
                                    style={{ backgroundColor: swatch.hex }}
                                />
                                <span>
                                    <span className="block font-semibold">
                                        {swatch.name}
                                    </span>
                                    <span className="block font-mono text-sm text-muted-foreground">
                                        {swatch.token}
                                    </span>
                                </span>
                                <span className="font-mono text-sm md:text-base">
                                    {swatch.hex}
                                </span>
                                <span className="col-start-2 text-sm text-muted-foreground md:col-start-auto">
                                    {swatch.use}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section
                    id="kontraszt"
                    title="AA-kontraszt"
                    lead="A rendszerben használt szöveg–alap párok, a böngészőben számolva (WCAG 2.2: normál szöveg ≥ 4,5:1, nagy szöveg és vezérlőkeret ≥ 3:1)."
                >
                    <div>
                        <table className="w-full text-left">
                            <thead>
                                <tr className="border-b-2 border-ink text-sm">
                                    <th className="py-2 pr-3 font-semibold">
                                        Minta
                                    </th>
                                    <th className="py-2 pr-3 font-semibold">
                                        Szöveg / alap
                                    </th>
                                    <th className="py-2 font-semibold">
                                        Arány
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {pairs.map((pair) => (
                                    <tr
                                        key={`${pair.text}-${pair.on}`}
                                        className="border-b border-line"
                                    >
                                        <td className="py-2 pr-3">
                                            <span
                                                className={cn(
                                                    'inline-flex min-h-10 items-center rounded-md px-3 whitespace-nowrap',
                                                    pair.kind === 'large'
                                                        ? 'text-xl font-extrabold'
                                                        : 'font-semibold',
                                                )}
                                                style={{
                                                    color: pair.fg,
                                                    backgroundColor: pair.bg,
                                                    boxShadow: `inset 0 0 0 1px ${HEX.line}`,
                                                }}
                                            >
                                                {pair.kind === 'border' ? (
                                                    <span
                                                        aria-hidden="true"
                                                        className="block h-6 w-16 rounded-md border-[3px] border-current"
                                                    />
                                                ) : (
                                                    'Árvíztűrő'
                                                )}
                                            </span>
                                        </td>
                                        <td className="py-2 pr-3">
                                            {pair.text} / {pair.on}
                                        </td>
                                        <td className="py-2">
                                            <Ratio
                                                value={contrast(
                                                    pair.fg,
                                                    pair.bg,
                                                )}
                                                large={pair.kind !== undefined}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <h3 className="mt-8 text-lg font-bold">Kerülendő párok</h3>
                    <ul className="mt-2 flex flex-col gap-1 text-sm">
                        {avoided.map((pair) => (
                            <li key={`${pair.text}-${pair.on}`}>
                                {pair.text} {pair.on} alapon:{' '}
                                <Ratio value={contrast(pair.fg, pair.bg)} />
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section
                    id="betuk"
                    title="Betűk"
                    lead="Helyben kiszolgált fontsource-betűk, latin és latin-ext (ő, ű) alkészlettel; a számok táblázatosak."
                >
                    <div className="flex flex-col gap-8">
                        <Specimen label="Atkinson Hyperlegible Next · 800 · 40 px">
                            <span className="text-[40px] leading-tight font-extrabold">
                                Várjuk szerdán Bodrival!
                            </span>
                        </Specimen>
                        <Specimen label="Atkinson Hyperlegible Next · 600 · 20 px">
                            <span className="text-xl font-semibold">
                                Árvíztűrő tükörfúrógép · ÁRVÍZTŰRŐ TÜKÖRFÚRÓGÉP
                                · ő ű Ő Ű
                            </span>
                        </Specimen>
                        <Specimen label="Atkinson Hyperlegible Next · 400 · 16 px">
                            <p className="max-w-[65ch]">
                                Kérjük, figyelje a kijelzőt! Ha az időpont
                                közben elfogy, a kitöltött adatok megmaradnak,
                                és a lista frissül. Sürgős esetben azonnal
                                szóljon a személyzetnek.
                            </p>
                        </Specimen>
                        <Specimen label="Atkinson Hyperlegible Mono · 500 · időoszlop">
                            <span className="font-mono text-lg font-medium">
                                10:00–10:10 · 16:00–16:30 · 18:20–18:50
                            </span>
                        </Specimen>
                        <Specimen label="Atkinson Hyperlegible Mono · 800 · behívókód">
                            <CallCode code="K7M4" className="text-6xl" />
                            <CallCode code="P5R2" className="text-6xl" />
                            <CallCode code="N8T3" className="text-6xl" />
                        </Specimen>
                    </div>
                </Section>

                <Section
                    id="jegycsonk"
                    title="Jegycsonk"
                    lead="TicketStub: 2 px tintakeret, két oldalt félköríves bevágás, szaggatott tépővonal. A bevágáson az alatta lévő felület látszik."
                >
                    <div className="flex flex-col gap-10">
                        <Specimen label="sm · várólista">
                            <TicketStub code="K7M4" size="sm">
                                <span className="block text-muted-foreground">
                                    Előjegyzés 16:00
                                </span>
                                <span className="block text-muted-foreground">
                                    vár 6 perce
                                </span>
                            </TicketStub>
                            <TicketStub code="P5R2" size="sm">
                                <span className="block text-muted-foreground">
                                    Időpont nélkül
                                </span>
                                <span className="block text-muted-foreground">
                                    vár 19 perce
                                </span>
                            </TicketStub>
                            <TicketStub code="H3N6" size="sm" />
                        </Specimen>
                        <Specimen label="md · lista, összesítő">
                            <TicketStub code="T8R3" label="Behívókód">
                                Karomvágás
                                <br />
                                16:30–16:40
                            </TicketStub>
                        </Specimen>
                        <Specimen label="lg · gazdi visszaigazolás">
                            <TicketStub code="K7M4" size="lg" label="Behívókód">
                                Mutassa
                                <br />a kijelzőn
                            </TicketStub>
                        </Specimen>
                        <Specimen label="xl · sorszámkiadó (tablet)">
                            <TicketStub
                                code="J4P7"
                                size="xl"
                                label="A behívókódja"
                            >
                                Figyelje
                                <br />a kijelzőt
                            </TicketStub>
                        </Specimen>
                        <Specimen label="Felületeken: fehér · hőpapír · alap · türkiz">
                            {[
                                'bg-white',
                                'bg-paper',
                                'bg-ground',
                                'bg-turquoise',
                            ].map((surface) => (
                                <div
                                    key={surface}
                                    className={cn(
                                        'rounded-lg border border-line p-6',
                                        surface,
                                    )}
                                >
                                    <TicketStub code="K7M4" size="sm" />
                                </div>
                            ))}
                        </Specimen>
                        <Specimen label="Jelmozdulat: beszakadás (200 ms; csökkentett mozgásnál azonnali)">
                            <div className="rounded-lg bg-turquoise p-6">
                                <TicketStub
                                    key={tearKey}
                                    code="K7M4"
                                    size="md"
                                    className="animate-tear-in motion-reduce:animate-none"
                                />
                            </div>
                            <Button
                                variant="outline"
                                onClick={() => setTearKey((key) => key + 1)}
                            >
                                Lejátszás
                            </Button>
                        </Specimen>
                    </div>
                </Section>

                <Section
                    id="kod"
                    title="Behívókód"
                    lead="CallCode: csak a kód, fix cellákban. A méretet a betűméret adja; képernyőolvasó betűnként olvassa."
                >
                    <div className="flex flex-col gap-6">
                        <p className="text-lg">
                            Szövegben: a <CallCode code="K7M4" /> kódú gazdit a
                            2. rendelőbe hívjuk.
                        </p>
                        <div className="rounded-lg bg-turquoise px-8 py-6">
                            <p className="text-sm font-extrabold tracking-[0.12em]">
                                MOST HÍVJUK
                            </p>
                            <CallCode
                                code="K7M4"
                                className="mt-2 text-[clamp(4rem,16vw,10rem)]"
                            />
                        </div>
                    </div>
                </Section>

                <Section
                    id="allapotok"
                    title="Állapotcímkék"
                    lead="StatusBadge: körvonalas címke, a jelentést a magyar szöveg hordozza. Pill: ugyanez állapoton kívüli jelölésre."
                >
                    <div className="flex flex-col gap-6">
                        <Specimen label="Foglalás">
                            {appointmentStatuses.map((status) => (
                                <StatusBadge key={status} status={status} />
                            ))}
                        </Specimen>
                        <Specimen label="Jegy">
                            {ticketStatuses.map((status) => (
                                <StatusBadge key={status} status={status} />
                            ))}
                        </Specimen>
                        <Specimen label="Pill tónusok">
                            {pillTones.map(({ tone, text }) => (
                                <Pill key={tone} tone={tone}>
                                    {text}
                                </Pill>
                            ))}
                        </Specimen>
                        <Specimen label="Hőpapíron és alapon" className="gap-6">
                            {['bg-paper', 'bg-ground'].map((surface) => (
                                <div
                                    key={surface}
                                    className={cn(
                                        'flex flex-wrap gap-2 rounded-lg p-4',
                                        surface,
                                    )}
                                >
                                    <StatusBadge status="pending" />
                                    <StatusBadge status="confirmed" />
                                    <StatusBadge status="cancelled" />
                                    <Pill tone="error">Sikertelen</Pill>
                                </div>
                            ))}
                        </Specimen>
                    </div>
                </Section>

                <Section
                    id="logo"
                    title="Logó"
                    lead="Teljes változat: kereszt és a rendelő teljes neve fehér lapon. Kompakt: kereszt és a rövid név a sávokra és mezőkre."
                >
                    <div className="flex flex-col gap-6">
                        <Specimen label="Teljes · fehér lapon (alap felületen)">
                            <div className="rounded-lg bg-ground p-6">
                                <Logo variant="full" className="w-72" />
                            </div>
                        </Specimen>
                        <Specimen label="Kompakt · mélytürkiz sávon · türkiz mezőn">
                            <div className="rounded-lg bg-teal px-5 py-4">
                                <Logo on="teal" className="text-lg" />
                            </div>
                            <div className="rounded-lg bg-turquoise px-5 py-4">
                                <Logo className="text-[22px]" />
                            </div>
                        </Specimen>
                    </div>
                </Section>

                <Section
                    id="gombok"
                    title="Gombok"
                    lead="A shadcn Button variánsai a tokenekre hangolva. Minden méret legalább 48 px magas; a fókusz 3 px-es tintakeret."
                >
                    <div className="flex flex-col gap-6">
                        <Specimen label="Variánsok">
                            <Button>K7M4 behívása</Button>
                            <Button variant="outline">Részletek</Button>
                            <Button variant="secondary">Mégse</Button>
                            <Button variant="ghost">Vissza a sorba</Button>
                            <Button variant="link">Telefonszám mutatása</Button>
                            <Button variant="destructive">Elutasítás</Button>
                        </Specimen>
                        <Specimen label="Tintagomb és sávgomb">
                            <div className="rounded-lg bg-turquoise p-4">
                                <Button variant="ink" size="lg">
                                    Nincs időpontom, kódot kérek
                                </Button>
                            </div>
                            <div className="flex gap-2 rounded-lg bg-teal p-4">
                                <Button variant="onBar">Ma</Button>
                                <Button
                                    variant="onBar"
                                    size="icon"
                                    aria-label="Következő nap"
                                >
                                    <ChevronRight />
                                </Button>
                            </div>
                        </Specimen>
                        <Specimen label="Méretek: sm · default · lg · xl · icon">
                            <Button size="sm">Kicsi</Button>
                            <Button>Alap</Button>
                            <Button size="lg">Nagy</Button>
                            <Button size="xl" variant="ink">
                                Kódot kérek
                            </Button>
                            <Button
                                size="icon"
                                variant="outline"
                                aria-label="Hívás"
                            >
                                <Phone />
                            </Button>
                        </Specimen>
                        <Specimen label="Letiltva · küldés közben">
                            <Button disabled>Időpont foglalása</Button>
                            <Button disabled>
                                <Spinner decorative />
                                Kérelem elküldése…
                            </Button>
                            <Button variant="ink" disabled>
                                <Spinner decorative />
                                Kód kérése…
                            </Button>
                        </Specimen>
                    </div>
                </Section>

                <Section
                    id="surgos"
                    title="Sürgős felirat"
                    lead="UrgentNotice: a sorszámkiadó mindkét képernyőjén, a képernyő alján."
                >
                    <UrgentNotice className="rounded-lg" />
                </Section>

                <Section
                    id="kapcsolat"
                    title="Kapcsolatjelzés"
                    lead="ConnectionState: online állapotban nem látszik. Offline-nál a felület az elavult kódokat is elrejti."
                >
                    <div className="flex flex-col gap-4">
                        <ConnectionState
                            status="reconnecting"
                            className="rounded-lg border-x"
                        />
                        <ConnectionState
                            status="offline"
                            className="rounded-lg"
                        />
                        <ConnectionState status="online" />
                    </div>
                </Section>

                <Section
                    id="formazok"
                    title="Magyar formázók"
                    lead="resources/js/lib/format.ts: hu-HU, Europe/Budapest, a böngésző időzónájától függetlenül."
                >
                    <dl className="grid grid-cols-1 gap-x-8 gap-y-3 sm:grid-cols-[16rem_1fr]">
                        <dt className="font-mono text-sm text-muted-foreground">
                            formatDay
                        </dt>
                        <dd>{formatDay(DEMO_DATE)}</dd>
                        <dt className="font-mono text-sm text-muted-foreground">
                            formatDate
                        </dt>
                        <dd>{formatDate(DEMO_DATE)}</dd>
                        <dt className="font-mono text-sm text-muted-foreground">
                            formatTime
                        </dt>
                        <dd className="font-mono">
                            {formatTime(demoAt('16:00'))}
                        </dd>
                        <dt className="font-mono text-sm text-muted-foreground">
                            formatTimeRange
                        </dt>
                        <dd className="font-mono">
                            {formatTimeRange(demoAt('16:00'), demoAt('16:30'))}
                        </dd>
                        <dt className="font-mono text-sm text-muted-foreground">
                            formatDuration
                        </dt>
                        <dd>
                            {[10, 30, 60, 90].map(formatDuration).join(' · ')}
                        </dd>
                        <dt className="font-mono text-sm text-muted-foreground">
                            formatWaiting · waitTier
                        </dt>
                        <dd className="flex flex-wrap gap-x-4">
                            {waitingExamples.map((since) => (
                                <span key={since}>
                                    {formatWaiting(since, DEMO_STAFF_NOW)} (
                                    {
                                        TIER_LABELS[
                                            waitTier(
                                                minutesBetween(
                                                    since,
                                                    DEMO_STAFF_NOW,
                                                ),
                                            )
                                        ]
                                    }
                                    )
                                </span>
                            ))}
                        </dd>
                    </dl>
                </Section>
            </div>
        </StaffLayout>
    );
}
