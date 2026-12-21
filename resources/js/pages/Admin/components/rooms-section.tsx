import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { describedBy, Field } from '@/components/foglalo/field';
import { Section } from '@/components/foglalo/section';
import { Button } from '@/components/ui/button';
import { DialogClose } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    destroy as destroyRoom,
    store as storeRoom,
} from '@/routes/admin/schedule/rooms';
import type { Room } from '@/types/foglalo';

/**
 * Rendelők: a behívás célállomásai. Az orvos alapértelmezett rendelője a Fiókok oldalon, a heti váltás a műszakoknál
 * állítható; behíváskor a célállomás ebből a listából választható.
 */
export function RoomsSection({
    rooms,
    local = false,
    onLocalChange,
}: {
    rooms: Room[];
    /** Előnézet: a lista helyben változik. */
    local?: boolean;
    onLocalChange: (rooms: Room[]) => void;
}) {
    const [name, setName] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [deleting, setDeleting] = useState<Room | null>(null);

    function add() {
        const trimmed = name.trim();
        const found =
            trimmed === ''
                ? 'Adja meg a rendelő nevét, pl. 2. rendelő!'
                : trimmed.length > 40
                  ? 'A rendelő neve legfeljebb 40 karakter lehet.'
                  : rooms.some((room) => room.name === trimmed)
                    ? 'Ilyen nevű rendelő már van.'
                    : null;
        setError(found);

        if (found) {
            return;
        }

        if (!local) {
            router.post(
                storeRoom.url(),
                { name: trimmed },
                {
                    preserveScroll: true,
                    onSuccess: () => setName(''),
                    onError: (server) => setError(server.name ?? null),
                },
            );

            return;
        }

        onLocalChange(
            [...rooms, { id: Date.now(), name: trimmed }].sort((a, b) =>
                a.name.localeCompare(b.name, 'hu'),
            ),
        );
        setName('');
        toast.success('Rendelő felvéve.');
    }

    function remove(room: Room) {
        setDeleting(null);

        if (!local) {
            router.delete(destroyRoom.url(room.id), { preserveScroll: true });

            return;
        }

        onLocalChange(rooms.filter((item) => item.id !== room.id));
        toast.success('Rendelő törölve.');
    }

    return (
        <Section
            id="rendelok"
            title="Rendelők"
            description="Behíváskor a célállomás ebből a listából választható. Az orvos alapértelmezett rendelője a Fiókok oldalon, a heti váltás a műszakoknál állítható."
        >
            <div className="flex flex-col gap-4">
                {rooms.length > 0 ? (
                    <ul className="flex flex-wrap gap-2">
                        {rooms.map((room) => (
                            <li
                                key={room.id}
                                className="flex items-center gap-1 rounded-lg border border-line bg-white py-1 pr-1 pl-3 text-[15px] font-semibold"
                            >
                                {room.name}
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => setDeleting(room)}
                                    aria-label={`Rendelő törlése: ${room.name}`}
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-[15px] text-mute">
                        Még nincs rendelő. Felvétel nélkül a célállomás szabad
                        szöveg.
                    </p>
                )}
                <form
                    className="flex flex-wrap items-start gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        add();
                    }}
                >
                    <Field
                        id="uj-rendelo"
                        label="Új rendelő neve"
                        error={error}
                        className="w-64"
                    >
                        <Input
                            id="uj-rendelo"
                            value={name}
                            onChange={(event) => {
                                setName(event.target.value);
                                setError(null);
                            }}
                            placeholder="pl. 2. rendelő"
                            autoComplete="off"
                            aria-invalid={error ? true : undefined}
                            aria-describedby={describedBy(
                                'uj-rendelo',
                                null,
                                error,
                            )}
                        />
                    </Field>
                    <Button type="submit" variant="outline" className="mt-7">
                        <Plus aria-hidden="true" />
                        Felvétel
                    </Button>
                </form>
            </div>

            <AppDialog
                open={deleting !== null}
                onClose={() => setDeleting(null)}
                title="Rendelő törlése"
                description="Az orvosok alapértelmezése és a műszakok rendelője üres lesz. A korábbi behívások szövege megmarad."
                footer={
                    <>
                        <DialogClose asChild>
                            <Button variant="outline">Mégse</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() => deleting && remove(deleting)}
                        >
                            Rendelő törlése
                        </Button>
                    </>
                }
            >
                {deleting && <p className="text-[15px]">{deleting.name}</p>}
            </AppDialog>
        </Section>
    );
}
