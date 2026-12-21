import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

export type Login = { email: string; password: string };

export type WaitingRoomFixture = {
    admin: Login;
    staff: { a: Login & { name: string }; b: Login & { name: string } };
    devices: { kiosk: string; display: string };
    arrivalUrl: string;
};

type Visit = { email: string; petName: string };

/** Database\Seeders\E2e\Atvetel04Scenario: a címekben a futás runId-je; a két visszaigazolt vizit A-nál, levéllel. */
export type Atvetel04Fixture = {
    runId: string;
    admin: Login;
    staff: { a: Login & { name: string }; b: Login & { name: string } };
    services: { automatic: string; manual: string };
    appointments: {
        arrivable: Visit & { note: string; arrivalUrl: string };
        tooEarly: Visit & { note: string; arrivalUrl: string };
        pending: Visit;
        /** A-nál mára függő kérelmek (+ 90 és + 120 perc), a napi nézet elbírálásához. */
        approve: Visit;
        reject: Visit;
        /** B holnapi vizitje, „sikertelen” visszaigazoló levéllel (Levélhibák). */
        failedMail: Visit;
    };
};

/**
 * A forgatókönyv betöltése az E2E-példányban (`foglalo:e2e-prepare`, Database\Seeders\E2e\<Név>Scenario):
 * a foglalo_test újraépül, a válasz a belépési adatok, párosítókódok és linkek. Csak a globalSetup zárja alatt hívható.
 */
export function prepareScenario<T>(scenario: string): T {
    const output = execFileSync(
        'docker',
        [
            'compose',
            '-f',
            'compose.yaml',
            '-f',
            'compose.e2e.yaml',
            'exec',
            '-T',
            'app-e2e',
            'php',
            'artisan',
            'foglalo:e2e-prepare',
            scenario,
        ],
        { cwd: resolve(import.meta.dirname, '../../..'), encoding: 'utf8' },
    );

    return JSON.parse(output) as T;
}
