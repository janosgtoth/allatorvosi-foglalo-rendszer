import type { SVGAttributes } from 'react';

/** A kereszt-jel (a Laravel-alaplogó helyén). A teljes logó: components/foglalo/logo.tsx. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="-1 -1 26 26"
            xmlns="http://www.w3.org/2000/svg"
        >
            <path
                d="M9 1.75h6.25v7h7v6.5h-7v7H9v-7H1.75v-6.5H9z"
                transform="rotate(-4 12 12)"
            />
        </svg>
    );
}
