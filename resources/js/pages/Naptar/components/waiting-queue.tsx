import { CircleCheck, Megaphone, MonitorOff } from 'lucide-react';
import type { ReactNode } from 'react';
import { StubInfo } from '@/components/foglalo/queue-stub';
import { StatusBadge } from '@/components/foglalo/status-badge';
import { TicketStub } from '@/components/foglalo/ticket-stub';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { displayWarning, useClock } from '@/lib/device-status';
import type { DisplayStatus } from '@/lib/device-status';
import { SPECIES_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import type { IsoDateTime, QueueTicket } from '@/types/foglalo';
import { ticketCommands } from '@/lib/staff-commands';
import type { CommandContext } from '@/lib/staff-commands';
import { CommandList } from './command-buttons';

/** A célállomás-választó üres értéke: a Radix nem enged üres szöveget. */
const NO_ROOM = 'nincs';

type WaitingQueueProps = {
    queue: QueueTicket[];
    now: IsoDateTime;
    /** A várótermi kijelző állapota (null: nincs behívási jog). */
    displayStatus?: DisplayStatus | null;
    selected: QueueTicket | undefined;
    onSelect: (ticketId: number) => void;
    onDestinationChange: (destination: string) => void;
    /** A választható célállomások; üresen szabad szöveg. */
    rooms?: string[];
    ctx: CommandContext;
    /** A lista alján: a kódkiadás kapcsolója. */
    children?: ReactNode;
};

/**
 * Belső foglalás jegyénél: a gazdi a kódot legfeljebb e-mailben kapta, ezért név szerint kell szólítani. Csak a személyzet
 * látja, a kijelzőre név nem kerül.
 */
function CallByName({ ticket }: { ticket: QueueTicket }) {
    const caller = ticket.callByName;
    const names = [caller?.ownerName, caller?.petName].filter(Boolean);

    if (!caller || names.length === 0) {
        return null;
    }

    return (
        <div
            role="note"
            aria-label={`Név szerinti behívás: ${ticket.code}`}
            className="flex gap-2.5 rounded-lg border border-line bg-white px-3 py-2.5 text-[15px]"
        >
            <Megaphone
                aria-hidden="true"
                className="mt-0.5 size-5 shrink-0"
                strokeWidth={2}
            />
            <div className="flex flex-col gap-0.5">
                <p className="font-semibold">
                    Szólítsa név szerint: {names.join(' · ')}
                </p>
                <p className="text-pretty text-mute">
                    {caller.codeSent
                        ? 'Belső foglalás: a kódot csak e-mailben kapta meg.'
                        : 'Belső foglalás e-mail-cím nélkül: nem kapott behívókódot.'}
                </p>
            </div>
        </div>
    );
}

/** QR-ról kért jegy részletei: a gazdi panasza és az állatfaja. Csak a személyzet látja. */
function TicketDetails({ ticket }: { ticket: QueueTicket }) {
    if (!ticket.complaint) {
        return null;
    }

    return (
        <dl
            aria-label={`Részletek: ${ticket.code}`}
            className="flex flex-col gap-0.5 rounded-lg border border-line bg-white px-3 py-2.5 text-[15px]"
        >
            <dt className="text-[13px] font-semibold text-mute">Panasz</dt>
            <dd className="text-pretty">{ticket.complaint}</dd>
            {ticket.species && (
                <>
                    <dt className="mt-1.5 text-[13px] font-semibold text-mute">
                        Állatfaj
                    </dt>
                    <dd>{SPECIES_LABELS[ticket.species]}</dd>
                </>
            )}
        </dl>
    );
}

/** Tájékoztat, ha a váróteremben senki nem látja a behívott kódot; a behívást nem tiltja. Saját óra: csak ez renderel másodpercenként. */
function DisplayAlert({
    status,
    now,
}: {
    status: DisplayStatus;
    now: IsoDateTime;
}) {
    const warning = displayWarning(status, useClock(now));

    if (!warning) {
        return null;
    }

    return (
        <div
            role="status"
            className="flex gap-3 rounded-lg border-2 border-amber-ink bg-white px-3 py-2.5"
        >
            <MonitorOff
                aria-hidden="true"
                className="mt-0.5 size-5 shrink-0 text-amber-ink"
                strokeWidth={2.25}
            />
            <p className="text-[15px] text-pretty">
                <span className="font-extrabold">{warning.title}</span>{' '}
                {warning.text}
            </p>
        </div>
    );
}

/** Ritka, romboló művelet nyitója: halk link, a megerősítés a párbeszédablakban történik. */
function VoidLink({ code, onClick }: { code: string; onClick: () => void }) {
    return (
        <Button
            variant="link"
            size="sm"
            onClick={onClick}
            className="self-center text-mute"
        >
            {code} érvénytelenítése
        </Button>
    );
}

export function WaitingQueue({
    queue,
    now,
    displayStatus = null,
    selected,
    onSelect,
    onDestinationChange,
    rooms = [],
    ctx,
    children,
}: WaitingQueueProps) {
    const waiting = queue.filter((t) => t.status === 'waiting');
    const mine = queue.filter((t) => t.status !== 'waiting' && t.isOwn);
    const others = queue.filter((t) => t.status !== 'waiting' && !t.isOwn);
    const call = selected && ticketCommands(selected, ctx)[0];

    return (
        <aside
            aria-labelledby="varolista-cim"
            className="flex flex-col gap-6 border-t-2 border-ink bg-paper px-5 py-4 lg:border-t-0 lg:border-l lg:border-line lg:px-4 xl:border-r"
        >
            <div className="flex items-baseline justify-between gap-4">
                <h2 id="varolista-cim" className="text-xl font-extrabold">
                    Várólista
                </h2>
                {waiting.length > 0 && (
                    <span className="text-sm text-mute">
                        {waiting.length} vár
                    </span>
                )}
            </div>

            {displayStatus && <DisplayAlert status={displayStatus} now={now} />}

            {mine.length > 0 && (
                <section
                    aria-labelledby="sajat-cim"
                    className="flex flex-col gap-3"
                >
                    <h3
                        id="sajat-cim"
                        className="text-sm font-semibold text-mute"
                    >
                        Saját
                    </h3>
                    {mine.map((ticket) => {
                        const commands = ticketCommands(ticket, ctx);
                        const voidCommand = commands.find(
                            (command) => command.tone === 'destructive',
                        );

                        return (
                            <div
                                key={ticket.id}
                                className="flex flex-col gap-2.5"
                            >
                                <TicketStub
                                    code={ticket.code}
                                    size="sm"
                                    className="flex w-full"
                                >
                                    <StubInfo ticket={ticket} now={now} />
                                </TicketStub>
                                <CallByName ticket={ticket} />
                                <TicketDetails ticket={ticket} />
                                <CommandList
                                    commands={commands.filter(
                                        (command) => command !== voidCommand,
                                    )}
                                    subject={ticket.code}
                                    className="grid grid-cols-2 *:first:col-span-2 md:grid-cols-3 md:*:first:col-span-1 lg:grid-cols-2 lg:*:first:col-span-2"
                                />
                                {voidCommand && (
                                    <VoidLink
                                        code={ticket.code}
                                        onClick={voidCommand.run}
                                    />
                                )}
                            </div>
                        );
                    })}
                </section>
            )}

            <section aria-labelledby="var-cim" className="flex flex-col gap-3">
                <h3 id="var-cim" className="text-sm font-semibold text-mute">
                    Várakozik
                </h3>
                {waiting.length === 0 ? (
                    <div className="rounded-lg border border-dashed border-mute px-4 py-5">
                        <p className="font-semibold">Senki nem vár.</p>
                        <p className="mt-1 text-[15px] text-pretty text-mute">
                            Az érkező gazdik kódja itt jelenik meg.
                        </p>
                    </div>
                ) : (
                    <>
                        <fieldset>
                            <legend className="sr-only">
                                Behívandó jegy kiválasztása
                            </legend>
                            <div className="grid gap-2 md:grid-cols-2 lg:grid-cols-1">
                                {waiting.map((ticket) => {
                                    const isSelected =
                                        ticket.id === selected?.id;

                                    return (
                                        <label
                                            key={ticket.id}
                                            className={cn(
                                                'relative block cursor-pointer rounded-[10px] p-1 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink',
                                                isSelected
                                                    ? 'bg-teal'
                                                    : 'hover:bg-ground',
                                            )}
                                        >
                                            <input
                                                type="radio"
                                                name="behivando"
                                                value={ticket.id}
                                                checked={isSelected}
                                                onChange={() =>
                                                    onSelect(ticket.id)
                                                }
                                                className="sr-only"
                                            />
                                            <TicketStub
                                                code={ticket.code}
                                                size="sm"
                                                className="flex w-full pr-12"
                                            >
                                                <StubInfo
                                                    ticket={ticket}
                                                    now={now}
                                                />
                                            </TicketStub>
                                            {isSelected && (
                                                <CircleCheck
                                                    aria-hidden="true"
                                                    className="absolute top-1/2 right-4 size-6 -translate-y-1/2 fill-teal text-white"
                                                    strokeWidth={2.5}
                                                />
                                            )}
                                        </label>
                                    );
                                })}
                            </div>
                        </fieldset>
                        {selected && (
                            <>
                                <CallByName ticket={selected} />
                                <TicketDetails ticket={selected} />
                            </>
                        )}
                        {/* Fekvő tableten a behívás mindig látszik: hosszú listánál a képernyő aljára tapad. */}
                        <div className="-mx-5 flex flex-col gap-2 border-t border-line bg-paper px-5 py-3 lg:sticky lg:bottom-0 lg:z-10 lg:-mx-4 lg:px-4 lg:shadow-[0_-12px_24px_-18px_rgba(16,40,42,0.45)]">
                            <div className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-3">
                                <Label
                                    htmlFor="celallomas"
                                    className="text-[15px]"
                                >
                                    Célállomás
                                    <span className="sr-only">
                                        {' '}
                                        (nem kötelező)
                                    </span>
                                </Label>
                                {rooms.length > 0 ? (
                                    <Select
                                        value={ctx.destination || NO_ROOM}
                                        onValueChange={(value) =>
                                            onDestinationChange(
                                                value === NO_ROOM ? '' : value,
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            id="celallomas"
                                            className="w-full text-[15px]"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NO_ROOM}>
                                                Nincs (csak a kód)
                                            </SelectItem>
                                            {/* A törölt rendelő a mai behívásokból még előjöhet. */}
                                            {(rooms.includes(ctx.destination) ||
                                            ctx.destination === ''
                                                ? rooms
                                                : [ctx.destination, ...rooms]
                                            ).map((room) => (
                                                <SelectItem
                                                    key={room}
                                                    value={room}
                                                >
                                                    {room}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                ) : (
                                    <Input
                                        id="celallomas"
                                        value={ctx.destination}
                                        onChange={(event) =>
                                            onDestinationChange(
                                                event.target.value,
                                            )
                                        }
                                        placeholder="pl. 2. rendelő"
                                        autoComplete="off"
                                    />
                                )}
                            </div>
                            {selected ? (
                                call && (
                                    <Button
                                        onClick={call.run}
                                        className="w-full"
                                    >
                                        {selected.code} behívása
                                    </Button>
                                )
                            ) : (
                                <p
                                    role="status"
                                    className="text-[15px] text-pretty text-mute"
                                >
                                    A kijelölt jegy már nem vár. Válassza ki,
                                    kit hív be.
                                </p>
                            )}
                        </div>
                        {selected && (
                            <VoidLink
                                code={selected.code}
                                onClick={() =>
                                    ctx.openDialog({
                                        kind: 'void',
                                        ticketId: selected.id,
                                    })
                                }
                            />
                        )}
                    </>
                )}
            </section>

            {others.length > 0 && (
                <section
                    aria-labelledby="mas-cim"
                    className="flex flex-col gap-2"
                >
                    <h3
                        id="mas-cim"
                        className="text-sm font-semibold text-mute"
                    >
                        Más munkatársnál
                    </h3>
                    <ul className="border-t border-line">
                        {others.map((ticket) => (
                            <li
                                key={ticket.id}
                                className="flex min-h-12 items-center gap-3 border-b border-line"
                            >
                                <span className="font-mono text-lg font-extrabold">
                                    {ticket.code}
                                </span>
                                <StatusBadge status={ticket.status} />
                                {ticket.destination && (
                                    <span className="ml-auto text-sm text-mute">
                                        {ticket.destination}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {children}
        </aside>
    );
}
