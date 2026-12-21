import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} – ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // Az oldalak a saját keretüket (Staff/Admin/Public/DeviceLayout) propsokkal renderelik.
            case /^(Gazdi|Naptar|Admin|Sorszam|Kijelzo|Preview)\//.test(name):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        // Tinta: a mélytürkiz sávon és a türkiz mezőn is látszik.
        color: '#1E2124',
    },
});

// This will set light / dark mode on load...
initializeTheme();
