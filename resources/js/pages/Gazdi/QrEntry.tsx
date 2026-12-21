import { ChoiceLink } from '@/components/foglalo/choice-link';
import { QrLayout, QrTitle } from './components/qr-layout';

export type QrEntryProps = {
    /** „Van időpontom”: behívókód + kisállat neve. */
    arrivalHref: string;
    /** „Nincs időpontom”: rövid panasz, utána behívókód. */
    walkInHref: string;
};

/** Az ajtómatrica QR-kódja ide visz (ADR-0001): két választás a gazdi saját telefonján. */
export default function QrEntry({ arrivalHref, walkInHref }: QrEntryProps) {
    return (
        <QrLayout title="Érkezés">
            <QrTitle>Megérkezett a rendelőbe?</QrTitle>
            <p className="mt-2 text-lg text-pretty">
                Válassza ki, melyik igaz Önre.
            </p>
            <div className="mt-6 flex flex-col gap-3">
                <ChoiceLink
                    size="lg"
                    href={arrivalHref}
                    title="Van időpontom"
                    detail="A behívókóddal és a kisállat nevével jelzi, hogy itt van."
                />
                <ChoiceLink
                    size="lg"
                    href={walkInHref}
                    title="Nincs időpontom"
                    detail="Röviden leírja a panaszt, és behívókódot kap."
                />
            </div>
        </QrLayout>
    );
}
