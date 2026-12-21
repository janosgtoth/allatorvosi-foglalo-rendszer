import PublicLayout from '@/layouts/public-layout';
import { formatDay, formatDuration, formatTime } from '@/lib/format';
import { BookingHead } from './components/booking-head';
import { ChoiceLink } from '@/components/foglalo/choice-link';
import type { ChoiceGroup, ChoiceOption, SelectionLine } from './types';

export type ChooseProps = {
    /** Az eddigi választások (pl. kategória, munkatárs). */
    picks: SelectionLine[];
    /** A szerver által szűrt elemek: csak aktív, nyilvános, foglalható ágak. */
    groups: ChoiceGroup[];
    backHref: string;
    /** „Legkorábbi időpont” út: a vizit után rögtön az első szabad kezdések jönnek. */
    earliest?: boolean;
};

function optionContent(option: ChoiceOption): {
    title: string;
    detail: string | null;
} {
    switch (option.kind) {
        case 'category':
        case 'staff':
            return {
                title: option.name,
                detail: option.serviceNames.join(', ') || null,
            };
        case 'service': {
            // A „Legkorábbi időpont” úton a hossz a sáv címében áll, itt az első szabad kezdés.
            const when =
                option.earliestAt === undefined
                    ? formatDuration(option.durationMin)
                    : option.earliestAt === null
                      ? 'A következő 30 napban nincs szabad online időpont'
                      : `Legkorábban: ${formatDay(option.earliestAt)}, ${formatTime(option.earliestAt)}`;

            return {
                title: option.name,
                detail:
                    option.approvalMode === 'manual'
                        ? `${when} · a rendelő hagyja jóvá`
                        : when,
            };
        }
        case 'anyone':
            return {
                title: 'Bárki',
                detail: 'Minden alkalmas munkatárs szabad időpontja',
            };
    }
}

function optionKey(option: ChoiceOption): string {
    return option.kind === 'anyone' ? 'anyone' : `${option.kind}-${option.id}`;
}

/**
 * Választólista a foglalás első lépéséhez: kategória › almenü › szolgáltatás, a munkatárs
 * (vagy „Bárki”), illetve munkatárs szerint az általa végezhető nyilvános vizitek.
 */
export default function Choose({
    picks,
    groups,
    backHref,
    earliest = false,
}: ChooseProps) {
    const choosingStaff = groups.some((group) =>
        group.options.some(
            (option) => option.kind === 'staff' || option.kind === 'anyone',
        ),
    );
    const title = choosingStaff
        ? 'Kihez szeretne menni?'
        : 'Milyen vizitre jön?';
    const empty = groups.every((group) => group.options.length === 0);

    return (
        <PublicLayout title={title} back={{ href: backHref }}>
            <BookingHead
                step="visit"
                title={title}
                lead={
                    earliest
                        ? 'Időtartam szerint csoportosítva, mindegyik mellett a legkorábbi szabad kezdés. A választás után kiválaszthatja, kihez megy.'
                        : undefined
                }
                picks={picks}
            />

            {empty ? (
                <p className="mt-8 text-lg text-pretty">
                    Itt most nincs online foglalható vizit. Kérjük, hívja a
                    rendelőt.
                </p>
            ) : (
                <div className="mt-7 flex flex-col gap-7">
                    {groups.map((group, index) => (
                        <section
                            key={group.heading ?? index}
                            className="flex flex-col gap-2.5"
                        >
                            {group.heading && (
                                <h2 className="text-base font-extrabold text-mute">
                                    {group.heading}
                                </h2>
                            )}
                            {group.options.map((option) => {
                                const content = optionContent(option);

                                return (
                                    <ChoiceLink
                                        key={optionKey(option)}
                                        href={option.href}
                                        title={content.title}
                                        detail={content.detail}
                                    />
                                );
                            })}
                        </section>
                    ))}
                </div>
            )}
        </PublicLayout>
    );
}
