import { cn } from '@/lib/utils';

export type CallCodeProps = {
    /** Négykarakteres behívókód, pl. "K7M4". */
    code: string;
    /** A méretet a betűméret adja (pl. `text-4xl`, `text-[30vh]`); alapból örökli. */
    className?: string;
};

/**
 * A behívókód fix cellákban: Atkinson Hyperlegible Mono 800, minden karakter egyforma
 * szélességű cellában, így a kód hossza és ritmusa minden felületen azonos.
 * Képernyőolvasó betűnként olvassa fel („K 7 M 4”).
 */
export function CallCode({ code, className }: CallCodeProps) {
    // A kódkészlet ASCII betű és szám, a split biztonságos.
    const characters = code.split('');

    return (
        <span className={cn('inline-flex font-mono font-extrabold', className)}>
            <span className="sr-only">{characters.join(' ')}</span>
            {/* A sormagasság itt áll: a hívó `text-*` osztálya mellett a cn kidobná a külsőről. */}
            <span aria-hidden="true" className="inline-flex leading-none">
                {characters.map((character, position) => (
                    <span
                        key={`${position}-${character}`}
                        className="inline-block w-[1.12ch] text-center"
                    >
                        {character}
                    </span>
                ))}
            </span>
        </span>
    );
}
