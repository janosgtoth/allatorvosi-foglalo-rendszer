import { http } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import type { FormEvent } from 'react';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatTime, formatTimeRange } from '@/lib/format';
import { rescheduleOptions } from '@/routes/staff/appointments';
import type {
    Appointment,
    IsoDate,
    IsoDateTime,
    SlotOption,
    StaffMember,
} from '@/types/foglalo';
import type { RescheduleOptions } from '../types';
import { ChoiceGroup } from './choice-group';

export type RescheduleOptionsLoader = (
    appointment: Appointment,
    date: IsoDate,
    staffId: number,
) => Promise<RescheduleOptions>;

/** GET /vizitek/{public_id}/atfoglalas: a szerver számolja a szabad kezdéseket (a vizit saját régi ideje szabad). */
export async function fetchRescheduleOptions(
    appointment: Appointment,
    date: IsoDate,
    staffId: number,
): Promise<RescheduleOptions> {
    const response = await http.getClient().request({
        method: 'get',
        url: rescheduleOptions.url(
            { appointment: appointment.publicId },
            { query: { nap: date, munkatars: staffId } },
        ),
        headers: { Accept: 'application/json' },
    });

    return JSON.parse(response.data) as RescheduleOptions;
}

type RescheduleDialogProps = {
    appointment: Appointment;
    /** A vizit rövid leírása (kisállat, szolgáltatás, idő). */
    summary: string;
    today: IsoDate;
    /** Csak adminnak: a munkatárs is cserélhető (03 K5). */
    staffOptions: StaffMember[] | null;
    loadOptions: RescheduleOptionsLoader;
    onConfirm: (startsAt: IsoDateTime, staffId: number) => void;
    onClose: () => void;
};

/**
 * Átfoglalás: nap, adminnál munkatárs, a szerver szabad kezdései, majd megerősítés. Az állapot marad;
 * visszaigazolt vizitnél új behívókód és új „Megérkeztem” link jön, a régi érvényét veszti (E1).
 */
export function RescheduleDialog({
    appointment,
    summary,
    today,
    staffOptions,
    loadOptions,
    onConfirm,
    onClose,
}: RescheduleDialogProps) {
    const formId = useId();
    const [date, setDate] = useState(appointment.startsAt.slice(0, 10));
    const [staffId, setStaffId] = useState(appointment.staffId);
    const [startsAt, setStartsAt] = useState<IsoDateTime | null>(null);
    // A betöltött lista a kérés kulcsával: elavult válasz nem írhatja felül a frissebbet. null: sikertelen.
    const [loaded, setLoaded] = useState<{
        key: string;
        slots: SlotOption[] | null;
    } | null>(null);
    const key = `${date}|${staffId}`;

    useEffect(() => {
        let active = true;

        loadOptions(appointment, date, staffId).then(
            (options) => active && setLoaded({ key, slots: options.slots }),
            () => active && setLoaded({ key, slots: null }),
        );

        return () => {
            active = false;
        };
    }, [appointment, date, staffId, key, loadOptions]);

    const result = loaded?.key === key ? loaded : null;
    // A jelenlegi időpont ugyanannál a munkatársnál nem átfoglalás.
    const slots = (result?.slots ?? []).filter(
        (slot) =>
            slot.staffId !== appointment.staffId ||
            new Date(slot.startsAt).getTime() !==
                new Date(appointment.startsAt).getTime(),
    );
    const chosen = slots.find((slot) => slot.startsAt === startsAt);

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!chosen) {
            return;
        }

        onConfirm(chosen.startsAt, staffId);
        onClose();
    }

    return (
        <AppDialog
            title="Átfoglalás"
            description={summary}
            onClose={onClose}
            className="sm:max-w-2xl"
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Mégse
                    </Button>
                    <Button type="submit" form={formId} disabled={!chosen}>
                        Átfoglalás
                    </Button>
                </>
            }
        >
            <form
                id={formId}
                noValidate
                onSubmit={submit}
                className="flex flex-col gap-6"
            >
                <div className="flex flex-wrap gap-4">
                    <div className="flex flex-col gap-2">
                        <Label htmlFor={`${formId}-nap`} className="text-base">
                            Nap
                        </Label>
                        <Input
                            id={`${formId}-nap`}
                            type="date"
                            min={today}
                            value={date}
                            onChange={(event) => {
                                if (event.target.value) {
                                    setDate(event.target.value);
                                    setStartsAt(null);
                                }
                            }}
                            className="w-auto text-base"
                        />
                    </div>
                    {staffOptions && (
                        <div className="flex flex-col gap-2">
                            <Label
                                htmlFor={`${formId}-munkatars`}
                                className="text-base"
                            >
                                Munkatárs
                            </Label>
                            <select
                                id={`${formId}-munkatars`}
                                value={staffId}
                                onChange={(event) => {
                                    setStaffId(Number(event.target.value));
                                    setStartsAt(null);
                                }}
                                className="min-h-12 rounded-md border border-input bg-white px-3 text-base text-ink"
                            >
                                {staffOptions.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.displayName}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>

                {result === null ? (
                    <p className="text-mute" aria-live="polite">
                        Szabad időpontok betöltése…
                    </p>
                ) : result.slots === null ? (
                    <p role="alert">
                        Az időpontokat most nem sikerült betölteni. Kérjük,
                        válasszon újra napot, vagy próbálja később!
                    </p>
                ) : slots.length === 0 ? (
                    <p aria-live="polite">
                        Ezen a napon nincs szabad kezdés. Kérjük, válasszon
                        másik napot!
                    </p>
                ) : (
                    <ChoiceGroup
                        legend="Új kezdés"
                        name={`${formId}-kezdes`}
                        options={slots.map((slot) => ({
                            value: slot.startsAt,
                            label: formatTime(slot.startsAt),
                        }))}
                        value={startsAt}
                        onChange={setStartsAt}
                        layout="grid grid-cols-4 sm:grid-cols-6"
                        mono
                    />
                )}

                <div
                    className="flex max-w-[60ch] flex-col gap-2 text-base"
                    aria-live="polite"
                >
                    {chosen && (
                        <p className="font-semibold">
                            Új időpont: {formatDate(chosen.startsAt)},{' '}
                            <span className="font-mono">
                                {formatTimeRange(
                                    chosen.startsAt,
                                    chosen.endsAt,
                                )}
                            </span>
                        </p>
                    )}
                    <p className="text-mute">
                        {appointment.status === 'confirmed'
                            ? 'A vizit visszaigazolt marad. A gazdi új behívókódot és új „Megérkeztem” linket kap, ha megadta az e-mail-címét; a régi kód és link érvényét veszti.'
                            : 'A kérelem továbbra is elbírálásra vár. Ha a gazdi megadta az e-mail-címét, értesítést kap az új időpontról.'}
                    </p>
                </div>
            </form>
        </AppDialog>
    );
}
