import { useId, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { FieldError } from '@/components/foglalo/field';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

/** Többsoros szövegmező az `Input` megjelenésével (a közös készletben nincs textarea). */
export const textareaClass =
    'min-h-24 w-full rounded-md border border-input bg-background px-3 py-2.5 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive';

type ConfirmDialogProps = {
    title: string;
    children: ReactNode;
    confirmLabel: string;
    destructive?: boolean;
    /** Kötelező indoklás (pl. érvénytelenítésnél). */
    reason?: { label: string; hint: string };
    onConfirm: (reason: string) => void;
    onClose: () => void;
};

/** Megerősítés romboló vagy levelet indító művelet előtt, opcionálisan kötelező indoklással. */
export function ConfirmDialog({
    title,
    children,
    confirmLabel,
    destructive = false,
    reason,
    onConfirm,
    onClose,
}: ConfirmDialogProps) {
    const formId = useId();
    const [text, setText] = useState('');
    const [error, setError] = useState<string | null>(null);

    function submit(event: FormEvent) {
        event.preventDefault();

        if (reason && !text.trim()) {
            setError('Kérjük, írja be az indoklást!');

            return;
        }

        onConfirm(text.trim());
        onClose();
    }

    return (
        <AppDialog
            title={title}
            onClose={onClose}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Mégse
                    </Button>
                    <Button
                        type="submit"
                        form={formId}
                        variant={destructive ? 'destructive' : 'default'}
                    >
                        {confirmLabel}
                    </Button>
                </>
            }
        >
            <form
                id={formId}
                noValidate
                onSubmit={submit}
                className="flex flex-col gap-5"
            >
                <div className="flex max-w-[60ch] flex-col gap-2 text-base">
                    {children}
                </div>
                {reason && (
                    <div className="flex flex-col gap-2">
                        <Label htmlFor={`${formId}-ok`} className="text-base">
                            {reason.label}
                        </Label>
                        <textarea
                            id={`${formId}-ok`}
                            value={text}
                            onChange={(event) => setText(event.target.value)}
                            aria-invalid={error ? true : undefined}
                            aria-describedby={`${formId}-sugo${error ? ` ${formId}-ok-hiba` : ''}`}
                            className={textareaClass}
                        />
                        <p id={`${formId}-sugo`} className="text-sm text-mute">
                            {reason.hint}
                        </p>
                        <FieldError id={`${formId}-ok`} error={error} />
                    </div>
                )}
            </form>
        </AppDialog>
    );
}
