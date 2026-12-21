import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Pill } from '@/components/foglalo/status-badge';
import { Button } from '@/components/ui/button';
import { atvetel05Events, atvetel05Expected } from '@/demo/waiting-room';
import DeviceLayout from '@/layouts/device-layout';
import { nextRedrawAt, selectDisplayState } from '@/lib/display-state';
import { formatTime } from '@/lib/format';
import { CallBoard } from '@/pages/Kijelzo/components/call-board';
import type { CallEvent } from '@/types/foglalo';

const MINUTE = 60_000;
/** Gyorsított demóidő: 1 valódi másodperc = 1 demóperc. */
const TICK_MS = 1000;
const CALL_VISIBLE_MS = 10 * MINUTE;

const STEPS = atvetel05Events.map((event, index) => ({
    event,
    letter: 'ABCDEC'[index],
    label: event.kind === 'repeat' ? 'ismétlése' : 'hívása',
}));

const EXPECTED: Record<
    number,
    { current: string; history: readonly string[] }
> = { 5: atvetel05Expected.afterE, 6: atvetel05Expected.afterRepeatC };

const START_MS = Date.parse(atvetel05Events[0].calledAt);

/**
 * CSAK ELŐNÉZET: az ATVETEL 05 sorozat (A–E hívása, C ismétlése) és a tízperces lejárat
 * lejátszása a valódi kijelzőlogikával. A vezérlősáv a valódi kijelzőn nincs.
 * Mélylink a képernyőképekhez: ?lepes=0–6 (lejátszott lépések), &perc=N (eltelt demóperc).
 */
export default function KijelzoSequence() {
    const { url } = usePage();
    const [played, setPlayed] = useState<CallEvent[]>(() =>
        STEPS.slice(0, readParam(url, 'lepes', STEPS.length)).map(
            (step) => step.event,
        ),
    );
    const [now, setNow] = useState(
        () =>
            (played.length > 0
                ? Date.parse(played[played.length - 1].calledAt)
                : START_MS) +
            readParam(url, 'perc', 60) * MINUTE,
    );
    const [running, setRunning] = useState(false);

    useEffect(() => {
        if (!running) {
            return;
        }

        const timer = window.setInterval(
            () => setNow((time) => time + MINUTE),
            TICK_MS,
        );

        return () => window.clearInterval(timer);
    }, [running]);

    const state = selectDisplayState(played, now);
    const redrawAt = nextRedrawAt(state);
    const next: (typeof STEPS)[number] | undefined = STEPS[played.length];
    const lastCallAt = played.at(-1)?.calledAt;
    // Az elvárt kép csak közvetlenül a hívás után érvényes; az idő múlásával a kódok lejárnak.
    const expected =
        lastCallAt && Date.parse(lastCallAt) === now
            ? EXPECTED[played.length]
            : undefined;

    function callNext() {
        if (!next) {
            return;
        }

        // Futó demóidőnél a hívás „most” történik, hogy ne legyen eleve lejárt.
        const at = Math.max(now, Date.parse(next.event.calledAt));
        setPlayed([
            ...played,
            {
                ...next.event,
                calledAt: new Date(at).toISOString(),
                expiresAt: new Date(at + CALL_VISIBLE_MS).toISOString(),
            },
        ]);
        setNow(at);
    }

    function restart() {
        setPlayed([]);
        setNow(START_MS);
        setRunning(false);
    }

    return (
        <DeviceLayout
            title="Behívókijelző – ATVETEL 05 (előnézet)"
            footer={
                <section
                    aria-label="Előnézeti vezérlő"
                    className="flex flex-col gap-2.5 border-t-2 border-ink bg-paper px-6 py-3 text-[15px]"
                >
                    <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <p className="font-semibold">
                            Előnézeti vezérlő – a valódi kijelzőn nincs
                        </p>
                        <p className="tabular-nums">
                            Demóidő{' '}
                            <span className="font-mono">
                                {formatTime(new Date(now))}
                            </span>
                            {redrawAt !== null && (
                                <>
                                    {' '}
                                    · következő lejárat{' '}
                                    <span className="font-mono">
                                        {formatTime(new Date(redrawAt))}
                                    </span>
                                </>
                            )}
                        </p>
                    </div>
                    <ol
                        aria-label="ATVETEL 05 sorozat"
                        className="flex flex-wrap gap-1.5"
                    >
                        {STEPS.map((step, index) => (
                            <li key={step.event.sequence}>
                                <Pill
                                    tone={
                                        index < played.length
                                            ? 'ink'
                                            : 'neutral'
                                    }
                                >
                                    <span>
                                        {step.letter} {step.label} ·{' '}
                                        <span className="font-mono">
                                            {step.event.code}
                                        </span>
                                    </span>
                                </Pill>
                            </li>
                        ))}
                    </ol>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            variant="ink"
                            onClick={callNext}
                            disabled={!next}
                        >
                            {next
                                ? `Következő: ${next.letter} ${next.label}`
                                : 'A sorozat véget ért'}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setRunning(!running)}
                        >
                            {running
                                ? 'Idő megállítása'
                                : 'Idő indítása (1 mp = 1 perc)'}
                        </Button>
                        <Button variant="outline" onClick={restart}>
                            Újrakezdés
                        </Button>
                    </div>
                    {expected && (
                        <p>
                            Elvárt: aktuális{' '}
                            <span className="font-mono font-semibold">
                                {expected.current}
                            </span>
                            , előzmény{' '}
                            <span className="font-mono font-semibold">
                                {expected.history.join(', ')}
                            </span>
                            .
                        </p>
                    )}
                </section>
            }
        >
            <CallBoard state={state} connection="online" />
        </DeviceLayout>
    );
}

/** Egész szám a lekérdezési paraméterből, 0 és max közé szorítva. */
function readParam(url: string, name: string, max: number): number {
    const value = Number.parseInt(
        new URL(url, 'http://elonezet').searchParams.get(name) ?? '',
        10,
    );

    return Number.isNaN(value) ? 0 : Math.min(Math.max(value, 0), max);
}
