import { useId } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Command } from '@/lib/staff-commands';

const variants = {
    primary: 'default',
    secondary: 'outline',
    destructive: 'outline',
} as const;

type CommandButtonProps = {
    command: Command;
    /** Képernyőolvasónak a gomb tárgya, pl. „Bodri” vagy „K7M4”. */
    subject?: string;
    className?: string;
};

/** Egy művelet gombja; tiltott állapotban a magyarázat a gomb alatt olvasható. */
export function CommandButton({
    command,
    subject,
    className,
}: CommandButtonProps) {
    const hintId = useId();
    const disabled = Boolean(command.disabledReason);

    return (
        <span className={cn('flex flex-col gap-1', className)}>
            <Button
                size="sm"
                variant={variants[command.tone]}
                disabled={disabled}
                aria-describedby={disabled ? hintId : undefined}
                onClick={command.run}
                className={cn(
                    'w-full px-4 text-[15px]',
                    command.tone === 'destructive' &&
                        'border-urgent-ink text-urgent-ink hover:bg-urgent-ink/8',
                )}
            >
                {command.label}
                {subject && <span className="sr-only">: {subject}</span>}
            </Button>
            {disabled && (
                <span
                    id={hintId}
                    className="max-w-[24ch] text-[13px] leading-snug text-mute"
                >
                    {command.disabledReason}
                </span>
            )}
        </span>
    );
}

/** Műveletsor (részletek, behívott jegy). */
export function CommandList({
    commands,
    subject,
    className,
}: {
    commands: Command[];
    subject?: string;
    className?: string;
}) {
    if (commands.length === 0) {
        return null;
    }

    return (
        <div className={cn('flex flex-wrap items-start gap-2', className)}>
            {commands.map((command) => (
                <CommandButton
                    key={command.key}
                    command={command}
                    subject={subject}
                />
            ))}
        </div>
    );
}
