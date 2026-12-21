import type { Auth } from '@/types/auth';
import type { ClinicInfo, PendingAlert } from '@/types/foglalo';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            clinic: ClinicInfo;
            sidebarOpen: boolean;
            pendingAlert: PendingAlert | null;
            [key: string]: unknown;
        };
    }
}
