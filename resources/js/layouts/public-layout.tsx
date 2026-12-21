import { Head, Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Logo } from '@/components/foglalo/logo';
import { cn } from '@/lib/utils';

export type PublicLayoutProps = {
    /** A böngészőfül címe, pl. „Időpont választása”. */
    title: string;
    /** Vissza-link a fejlécben (több lépéses foglalásnál). */
    back?: { href: string; label?: string };
    /** A tartalom (main) osztályai; alapból mobilos oszlop belső margóval. */
    className?: string;
    children: ReactNode;
};

/** Gazdi-keret: türkiz fejléc a kompakt logóval, alatta egy keskeny, mobilra szabott oszlop. */
export default function PublicLayout({
    title,
    back,
    className,
    children,
}: PublicLayoutProps) {
    return (
        <div className="flex min-h-dvh flex-col bg-background">
            <Head title={title} />
            <header className="bg-turquoise text-ink">
                {/* A logó a tartalommal egy vonalban kezdődik (px-5); a vissza-gomb a margóba lóg. */}
                <div className="mx-auto flex min-h-16 w-full max-w-xl items-center gap-1 px-5 py-3">
                    {back && (
                        <Link
                            href={back.href}
                            className="-ml-3 inline-flex size-12 shrink-0 items-center justify-center rounded-lg hover:bg-ink/10"
                        >
                            <ChevronLeft
                                aria-hidden="true"
                                className="size-7"
                                strokeWidth={2.5}
                            />
                            <span className="sr-only">
                                {back.label ?? 'Vissza'}
                            </span>
                        </Link>
                    )}
                    <Logo on="light" className="text-[22px]" />
                </div>
            </header>
            <main
                className={cn(
                    'mx-auto w-full max-w-xl flex-1 px-5 py-6',
                    className,
                )}
            >
                {children}
            </main>
        </div>
    );
}
