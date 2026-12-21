import { MapPin, Phone } from 'lucide-react';
import PublicLayout from '@/layouts/public-layout';
import type { ClinicInfo } from '@/types/foglalo';
import { ChoiceLink } from '@/components/foglalo/choice-link';
import { FacebookPage } from '@/components/foglalo/facebook-page';

/** Egy nyitvatartási sor, a szerver összevonásával: „Hétfő–péntek” · „10–20” vagy „zárva”. */
type OpeningRow = { days: string; hours: string };

export type HomeProps = {
    clinic: ClinicInfo;
    /** A három keresési út első lépése. */
    entries: { byService: string; byStaff: string; earliest: string };
    /** A heti minta; üres, ha nincs megadva. */
    openingHours: OpeningRow[];
    /** A foglalási horizonton belüli zárások és eltérő nyitvatartások. */
    openingExceptions: OpeningRow[];
    /** A Facebook Page Plugin iframe-címe; null, ha a FACEBOOK_PAGE_URL üres vagy nem facebook.com. */
    facebookEmbedUrl: string | null;
};

function OpeningList({ rows }: { rows: OpeningRow[] }) {
    return (
        <dl className="divide-y divide-line">
            {rows.map((row) => (
                <div
                    key={row.days}
                    className="flex items-baseline justify-between gap-4 py-2.5"
                >
                    <dt>{row.days}</dt>
                    <dd className="text-right font-semibold tabular-nums">
                        {row.hours}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** Gazdi kezdőoldal: a rendelő adatai a türkiz mezőben, alatta a három belépés és a nyitvatartás. */
export default function Home({
    clinic,
    entries,
    openingHours,
    openingExceptions,
    facebookEmbedUrl,
}: HomeProps) {
    return (
        <PublicLayout title="Időpontfoglalás" className="max-w-none px-0 py-0">
            <section className="bg-turquoise text-ink">
                <div className="mx-auto max-w-xl px-5 pt-2 pb-7">
                    <h1 className="text-[2rem] leading-tight font-extrabold text-balance">
                        Időpontfoglalás
                    </h1>
                    <p className="mt-1 text-lg font-semibold">{clinic.name}</p>
                    <ul className="mt-3 flex flex-col">
                        <li className="flex min-h-12 items-center gap-2.5">
                            <MapPin
                                aria-hidden="true"
                                className="size-5 shrink-0"
                                strokeWidth={2.25}
                            />
                            {clinic.address}
                        </li>
                        <li>
                            <a
                                href={`tel:${clinic.phone.replace(/\s+/g, '')}`}
                                className="inline-flex min-h-12 items-center gap-2.5 font-semibold underline decoration-2"
                            >
                                <Phone
                                    aria-hidden="true"
                                    className="size-5 shrink-0"
                                    strokeWidth={2.25}
                                />
                                {clinic.phone}
                            </a>
                        </li>
                    </ul>
                </div>
            </section>

            <div className="mx-auto flex max-w-xl flex-col gap-3 px-5 pt-7 pb-8">
                <h2 className="mb-1 text-lg font-extrabold">
                    Hogyan keressünk időpontot?
                </h2>
                <ChoiceLink
                    size="lg"
                    href={entries.byService}
                    title="Vizit típusa szerint"
                    detail="Előbb a vizitet választja ki, aztán a munkatársat."
                />
                <ChoiceLink
                    size="lg"
                    href={entries.byStaff}
                    title="Munkatárs szerint"
                    detail="Ha egy adott munkatárshoz szeretne menni."
                />
                <ChoiceLink
                    size="lg"
                    href={entries.earliest}
                    title="Legkorábbi időpont"
                    detail="A vizit kiválasztása után a leghamarabb szabad időpontokat mutatjuk."
                />
                <p className="mt-3 text-pretty text-mute">
                    Nem kell regisztrálnia. A foglalásról{' '}
                    <span className="whitespace-nowrap">e-mailt</span> küldünk.
                </p>
            </div>

            {openingHours.length > 0 && (
                <section
                    aria-labelledby="nyitvatartas"
                    className="mx-auto max-w-xl px-5 pb-10"
                >
                    <h2 id="nyitvatartas" className="text-lg font-extrabold">
                        Nyitvatartás
                    </h2>
                    <OpeningList rows={openingHours} />
                    {openingExceptions.length > 0 && (
                        <>
                            <h3 className="mt-5 font-extrabold">
                                Eltérések a következő hetekben
                            </h3>
                            <OpeningList rows={openingExceptions} />
                        </>
                    )}
                </section>
            )}
            {facebookEmbedUrl && <FacebookPage src={facebookEmbedUrl} />}
        </PublicLayout>
    );
}
