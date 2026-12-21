<?php

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/**
 * Valódi párhuzamos próba: minden feladat külön folyamatban (pcntl_fork), saját adatbázis-kapcsolaton fut,
 * és egyszerre indulnak (a szülő kizárólagos advisory zárára a gyerekek megosztottat kérnek). A visszatérési
 * értékeket a feladatok sorrendjében adja vissza; a gyerek kivétele RuntimeException a szülőben.
 * Csak DatabaseTruncation mellett hívható (a RefreshDatabase tranzakcióját a gyerekek nem látnák), és csak a foglalo_test-en.
 * A visszatérési érték szerializálható legyen (pl. azonosító, kód, modell).
 *
 * @param  Closure(): mixed  ...$tasks
 * @return array<int, mixed>
 */
function runConcurrently(Closure ...$tasks): array
{
    $gate = 202612150502;
    $assertTestDatabase = fn () => DB::scalar('select current_database()') === 'foglalo_test'
        ?: throw new RuntimeException('A párhuzamos próba csak a foglalo_test adatbázison futhat.');

    $assertTestDatabase();
    throw_if(DB::transactionLevel() > 0, LogicException::class, 'A runConcurrently nem futhat tranzakcióban: DatabaseTruncation kell, nem RefreshDatabase.');

    DB::select('select pg_advisory_lock(?)', [$gate]);
    // A gyerek ezt a hivatkozást megtartja: a szülő kapcsolata így nem záródik be a közös socketen.
    $parentPdo = DB::connection()->getPdo();
    $files = [];
    $pids = [];

    foreach (array_values($tasks) as $index => $task) {
        $files[$index] = tempnam(sys_get_temp_dir(), 'concurrent-');
        $pid = pcntl_fork();

        if ($pid === -1) {
            throw new RuntimeException('A pcntl_fork nem sikerült.');
        }

        if ($pid === 0) {
            try {
                DB::purge();
                $assertTestDatabase();
                DB::select('select pg_advisory_lock_shared(?)', [$gate]);
                $result = ['value' => $task()];
            } catch (Throwable $exception) {
                $result = ['error' => $exception::class.': '.$exception->getMessage()];
            }

            file_put_contents($files[$index], serialize($result));
            // SIGKILL: nincs destruktor és leállási kezelő, a PHPUnit és az örökölt kapcsolat érintetlen marad.
            posix_kill(posix_getpid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    // Rajt, ha minden gyerek a zárra vár. A határidő után is elenged: a korán hibázó gyerek hibája lent derül ki.
    $deadline = microtime(true) + 10;

    while (microtime(true) < $deadline
        && (int) DB::scalar("select count(*) from pg_locks where locktype = 'advisory' and not granted and ((classid::bigint << 32) | objid::bigint) = ?", [$gate]) < count($pids)) {
        usleep(5_000);
    }

    DB::select('select pg_advisory_unlock(?)', [$gate]);

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    return array_map(function (string $file): mixed {
        $result = unserialize((string) file_get_contents($file));
        unlink($file);

        if (! is_array($result)) {
            throw new RuntimeException('Egy párhuzamos feladat eredmény nélkül állt le.');
        }

        if (array_key_exists('error', $result)) {
            throw new RuntimeException('Egy párhuzamos feladat hibát dobott: '.$result['error']);
        }

        return $result['value'];
    }, $files);
}
