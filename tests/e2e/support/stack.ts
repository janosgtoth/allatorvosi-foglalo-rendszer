import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { expect } from '@playwright/test';

/**
 * Az E2E-példány konténerei a kiesési próbákhoz (ATVETEL 06/04). Csak a globalSetup tesztzárja alatt hívható,
 * és csak E2E-konténert érint: a fejlesztői app, web, reverb, db stb. kívül esik.
 */
type E2eService = 'app-e2e' | 'reverb-e2e' | 'web-e2e';

const services: readonly E2eService[] = ['app-e2e', 'reverb-e2e', 'web-e2e'];
const root = resolve(import.meta.dirname, '../../..');
const e2eFiles = ['-f', 'compose.yaml', '-f', 'compose.e2e.yaml'];
const offlineFile = ['-f', 'compose.e2e-offline.yaml'];
const internalEntrance = 'http://127.0.0.1:8090';

function compose(args: string[], env?: NodeJS.ProcessEnv): string {
    return execFileSync('docker', ['compose', ...args], {
        cwd: root,
        encoding: 'utf8',
        env,
    });
}

/** Megvárja, hogy a belső E2E-bejárat /up útvonala 200-at adjon (web-e2e és app-e2e is él). */
async function waitForUp(): Promise<void> {
    await expect
        .poll(
            async () =>
                (await fetch(`${internalEntrance}/up`).catch(() => null))
                    ?.status ?? 0,
            { message: 'Az E2E-példány /up útvonala', timeout: 60_000 },
        )
        .toBe(200);
}

/** Egy E2E-konténer leállítása vagy indítása (új konténer nem jön létre, a build mód marad). */
export async function e2eService(
    action: 'stop' | 'start',
    service: E2eService,
): Promise<void> {
    if (!services.includes(service)) {
        throw new Error(`Csak E2E-konténer állítható le: ${service}`);
    }

    compose([...e2eFiles, action, service]);

    if (action === 'start') {
        await waitForUp();
    }
}

/**
 * Az app-e2e és a reverb-e2e újralétrehozása az offline felülírással (`compose.e2e-offline.yaml`) vagy nélküle.
 * A futó app-e2e VITE_HOT_FILE-ját továbbadja, különben a konténer csendben dev módba váltana (06/01);
 * build módban utána ellenőrzi, hogy a /login nem a :5173-ról tölt.
 */
export async function recreateE2e(offline: boolean): Promise<void> {
    const hotFile = compose([
        ...e2eFiles,
        'exec',
        '-T',
        'app-e2e',
        'sh',
        '-c',
        'printenv VITE_HOT_FILE || true',
    ]).trim();

    compose(
        [
            ...e2eFiles,
            ...(offline ? offlineFile : []),
            'up',
            '-d',
            '--no-deps',
            'app-e2e',
            'reverb-e2e',
        ],
        { ...process.env, E2E_VITE_HOT_FILE: hotFile },
    );
    await waitForUp();

    if (process.env.E2E_BUILD_MODE === '1') {
        const login = await (await fetch(`${internalEntrance}/login`)).text();
        expect(login, 'Az app-e2e build módban maradt').not.toContain(':5173');
    }
}

/** Névfeloldás az app-e2e-ben (`getent hosts`): a cím, vagy null, ha a név nem oldható fel. */
export function resolveInAppE2e(host: string): string | null {
    try {
        return compose([
            ...e2eFiles,
            'exec',
            '-T',
            'app-e2e',
            'getent',
            'hosts',
            host,
        ]).trim();
    } catch {
        return null;
    }
}

/** PHP-kód az E2E-példány alkalmazásában (`artisan tinker`), a megadott E2E-konténerben (pl. ha az app-e2e áll). */
export function tinkerIn(service: E2eService, code: string): string {
    return compose([
        ...e2eFiles,
        'exec',
        '-T',
        service,
        'php',
        'artisan',
        'tinker',
        '--execute',
        code,
    ]);
}
