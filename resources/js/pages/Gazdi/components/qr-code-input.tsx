import { OTPInput } from 'input-otp';
import { cn } from '@/lib/utils';

/**
 * A behívókód karakterkészlete: nincs benne 0, O, Q, 1, I, L, B, G, S és Z.
 * shortcut: a szerver kódkészletének tükre; a WaitingRoom-modul elkészültekor onnan jöjjön.
 */
export const CALL_CODE_ALPHABET = 'ACDEFHJKMNPRTUVWXY23456789';
export const CALL_CODE_LENGTH = 4;

const ALLOWED = `${CALL_CODE_ALPHABET}${CALL_CODE_ALPHABET.toLowerCase()}`;
const PATTERN = `^[${ALLOWED}]+$`;

/**
 * Négycellás behívókód-mező. Egyetlen valódi szövegmező van alatta (címke, képernyőolvasó,
 * beillesztés működik); kisbetűt is elfogad, de nagybetűvel tárolja, a kódkészleten
 * kívüli karaktert nem engedi beírni.
 */
export function CodeInput({
    id,
    value,
    onChange,
    invalid,
    describedBy,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    invalid: boolean;
    describedBy?: string;
}) {
    return (
        <OTPInput
            id={id}
            name="code"
            maxLength={CALL_CODE_LENGTH}
            value={value}
            onChange={(next) => onChange(next.toUpperCase())}
            pattern={PATTERN}
            pasteTransformer={(pasted) => pasted.replace(/[\s-]/g, '')}
            onPaste={(event) => {
                // Teljes kód beillesztése felülírja a kitöltött mezőt: az input-otp a kijelölt utolsó cellától illesztene (XDNY → XDNX).
                const pasted = event.clipboardData
                    .getData('text/plain')
                    .replace(/[\s-]/g, '');

                if (
                    pasted.length === CALL_CODE_LENGTH &&
                    new RegExp(PATTERN).test(pasted)
                ) {
                    onChange(pasted.toUpperCase());
                }
            }}
            inputMode="text"
            autoCapitalize="characters"
            autoComplete="off"
            autoCorrect="off"
            spellCheck={false}
            aria-invalid={invalid || undefined}
            aria-describedby={describedBy}
            containerClassName="flex w-fit gap-2.5"
            render={({ slots }) =>
                slots.map((slot, index) => (
                    <span
                        key={index}
                        aria-hidden="true"
                        className={cn(
                            'relative flex h-20 w-[4.5rem] items-center justify-center rounded-lg border-2 bg-white font-mono text-[2.75rem] leading-none font-extrabold',
                            invalid ? 'border-urgent-ink' : 'border-ink',
                            slot.isActive &&
                                'outline-3 outline-offset-2 outline-ink',
                        )}
                    >
                        {slot.char}
                        {slot.hasFakeCaret && (
                            <span className="absolute h-10 w-0.5 bg-ink motion-safe:animate-pulse" />
                        )}
                    </span>
                ))
            }
        />
    );
}
