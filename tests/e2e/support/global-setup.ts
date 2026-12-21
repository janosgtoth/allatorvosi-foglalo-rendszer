import { spawn } from 'node:child_process';
import { once } from 'node:events';

/**
 * Egy zár a megadott konténerben, amíg a visszaadott függvényt meg nem hívjuk. A zárat egy nyitva tartott
 * `docker compose exec` tartja: ha a futás bármiért véget ér, a bemenete bezárul, a `cat` kilép, és a zár felszabadul.
 */
async function holdLock(
    service: string,
    lockFile: string,
    name: string,
): Promise<() => Promise<void>> {
    console.log(`Várakozás a ${name}ra (${lockFile})…`);

    const holder = spawn(
        'docker',
        [
            'compose',
            'exec',
            '-T',
            service,
            'flock',
            lockFile,
            'sh',
            '-c',
            'echo LOCKED; cat > /dev/null',
        ],
        { stdio: ['pipe', 'pipe', 'inherit'] },
    );

    await new Promise<void>((resolve, reject) => {
        holder.stdout.on('data', (chunk: Buffer) => {
            if (chunk.toString().includes('LOCKED')) {
                resolve();
            }
        });
        holder.on('exit', (code) =>
            reject(
                new Error(
                    `A ${name} nem szerezhető meg (kilépési kód: ${code}).`,
                ),
            ),
        );
    });

    return async () => {
        holder.stdin.end();
        await once(holder, 'exit');
    };
}

/**
 * A Pest-tel közös tesztzár (/tmp/foglalo-test.lock az app konténerben) a teljes futás alatt, különben egy párhuzamos
 * RefreshDatabase letörölné az E2E-adatot. Build módban (az E2E-példány oldala nem a :5173-ról tölt) a build-zár
 * (/tmp/foglalo-build.lock a vite konténerben) is, hogy futás közben ne cserélődjön ki a public/build. A módot az
 * E2E_BUILD_MODE adja tovább a próbáknak (külső kérések őre).
 */
export default async function globalSetup(): Promise<() => Promise<void>> {
    const releaseTestLock = await holdLock(
        'app',
        '/tmp/foglalo-test.lock',
        'tesztzár',
    );

    const loginHtml = await (await fetch('http://127.0.0.1:8090/login')).text();
    const buildMode = !loginHtml.includes(':5173');
    process.env.E2E_BUILD_MODE = buildMode ? '1' : '0';
    console.log(
        buildMode
            ? 'Build mód: az E2E-példány a public/build-et szolgálja ki.'
            : 'Dev mód: az E2E-példány a Vite dev szerverről tölt.',
    );

    const releaseBuildLock = buildMode
        ? await holdLock('vite', '/tmp/foglalo-build.lock', 'build-zár')
        : async () => {};

    return async () => {
        await releaseBuildLock();
        await releaseTestLock();
    };
}
