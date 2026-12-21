import { Link } from '@inertiajs/react';
import { DEMO_NOTICE } from '@/demo/clinic';
import StaffLayout from '@/layouts/staff-layout';

type PreviewRoute = {
    name: string;
    uri: string;
    component: string | null;
};

const SURFACE_LABELS: Record<string, string> = {
    system: 'Vizuális rendszer',
    gazdi: 'Gazdi',
    naptar: 'Munkatárs – napi nézet',
    admin: 'Admin',
    sorszam: 'Sorszámkiadó',
    kijelzo: 'Behívókijelző',
};

const SURFACE_ORDER = Object.keys(SURFACE_LABELS);

/** A `preview.` névelőtagú útvonalak automatikus listája, felületenként csoportosítva. */
export default function PreviewIndex({ routes }: { routes: PreviewRoute[] }) {
    const groups = new Map<string, PreviewRoute[]>();

    for (const route of routes) {
        const surface = route.name.split('.')[1] ?? 'egyéb';
        groups.set(surface, [...(groups.get(surface) ?? []), route]);
    }

    const ordered = [...groups.entries()].sort(
        ([a], [b]) =>
            (SURFACE_ORDER.indexOf(a) + 1 || 99) -
            (SURFACE_ORDER.indexOf(b) + 1 || 99),
    );

    return (
        <StaffLayout title="Előnézet" chip="Demóadat">
            <div className="mx-auto max-w-4xl px-5 py-10">
                <p className="max-w-[65ch] text-lg text-muted-foreground">
                    Csak helyi környezetben érhető el. {DEMO_NOTICE} A lista a{' '}
                    <code className="font-mono">preview.</code> névelőtagú
                    útvonalakból készül.
                </p>

                <div className="mt-10 flex flex-col gap-12">
                    {ordered.map(([surface, items]) => (
                        <section key={surface} aria-labelledby={`f-${surface}`}>
                            <h2
                                id={`f-${surface}`}
                                className="text-2xl font-extrabold"
                            >
                                {SURFACE_LABELS[surface] ?? surface}
                            </h2>
                            <ul className="mt-3 border-t border-line">
                                {items.map((route) => (
                                    <li
                                        key={route.name}
                                        className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 border-b border-line py-2"
                                    >
                                        {route.uri.includes('{') ? (
                                            <span className="py-3 font-mono font-medium">
                                                {route.uri}
                                            </span>
                                        ) : route.component ? (
                                            <Link
                                                href={route.uri}
                                                className="inline-flex min-h-12 items-center font-mono font-medium text-teal-ink underline"
                                            >
                                                {route.uri}
                                            </Link>
                                        ) : (
                                            <a
                                                href={route.uri}
                                                className="inline-flex min-h-12 items-center font-mono font-medium text-teal-ink underline"
                                            >
                                                {route.uri}
                                            </a>
                                        )}
                                        <span className="text-sm text-muted-foreground">
                                            {route.component}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
            </div>
        </StaffLayout>
    );
}
