import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

export type AppDialogProps = {
    title: string;
    description?: ReactNode;
    /** Állapotból vezérelt ablaknál; alapból nyitva (a hívó a feltétellel rendereli). */
    open?: boolean;
    onClose: () => void;
    /** A görgethető törzs alatti gombsor (submitnél `form` attribútummal). Nélküle a törzs adja a gombokat. */
    footer?: ReactNode;
    /** A tartalom osztályai, pl. szélesebb ablakhoz `sm:max-w-3xl`. */
    className?: string;
    children?: ReactNode;
};

/**
 * A felületek párbeszédablaka a közös `DialogContent`-re építve: fejléc címmel és leírással,
 * görgethető törzs, opcionális gombsor. A 48 px-es „Bezárás” gombot, a fókuszcsapdát, az Esc-et
 * és a fókusz-visszaadást a `DialogContent` adja. Nyitáskor eltűnik a korábbi visszajelzés,
 * hogy ne takarja a gombokat.
 */
export function AppDialog({
    title,
    description,
    open = true,
    onClose,
    footer,
    className,
    children,
}: AppDialogProps) {
    useEffect(() => {
        if (open) {
            toast.dismiss();
        }
    }, [open]);

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                // Leírás nélkül így némul el a Radix figyelmeztetése; leírással a Radix köti be.
                {...(description ? {} : { 'aria-describedby': undefined })}
                className={cn(
                    'flex max-h-[calc(100dvh-2rem)] flex-col gap-0 p-0',
                    className,
                )}
            >
                <div className="border-b border-line py-3 pr-16 pl-6">
                    <div className="pt-2.5">
                        <DialogTitle>{title}</DialogTitle>
                        {description && (
                            <DialogDescription className="mt-1.5 text-base">
                                {description}
                            </DialogDescription>
                        )}
                    </div>
                </div>
                {children && (
                    <div className="overflow-y-auto px-6 py-5">{children}</div>
                )}
                {footer && (
                    <div className="flex flex-wrap justify-end gap-3 border-t border-line px-6 py-4">
                        {footer}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
