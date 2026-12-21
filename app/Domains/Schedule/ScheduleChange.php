<?php

namespace App\Domains\Schedule;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A beosztás egyetlen írási útja ütközésellenőrzéssel (KOVETELMENYEK 3. utolsó pont; MUSZAKI-TERV 3.7). Menete:
 *
 * 1. tranzakció rövid lock_timeouttal, majd zárolás a ScheduleLock sorrendjében: globális változásnál (nyitvatartás,
 *    teljes rendelős bejegyzés, hétváltás) kizárólagos rendelői zár, munkatársinál megosztott, utána a munkatárs sora;
 * 2. a változás alkalmazása;
 * 3. az érintett jövőbeli élő vizitek (függő vagy visszaigazolt, ends_at > most) ellenőrzése a Placement szabályával
 *    az új állapoton; munkatársi változásnál csak az övéi, globálisnál mindenkié;
 * 4. ütközésnél visszagörgetés és ScheduleConflictException, különben véglegesítés és napló (csak azonosítók).
 *
 * Ütközés az a vizit, amely a változás előtt elhelyezhető volt, utána nem: a már korábban sem illeszkedő (pl. átvett régi)
 * vizit nem akasztja meg a beosztás felépítését. Próba módban ($dryRun) ugyanez fut, de mindig visszagörget.
 * Lejárt zárnál ValidationException a BUSY_MESSAGE szöveggel. Minden művelet kivétele ugyanez.
 */
class ScheduleChange
{
    public const LOCK_TIMEOUT_MS = 3000;

    public const BUSY_MESSAGE = 'A beosztást most nem lehet menteni, mert közben foglalás történik. Próbálja újra!';

    public function __construct(private Placement $placement) {}

    /**
     * Új bejegyzés vagy sáv. A sáv tervezete (published_at null) nem számít; a 06 a tervezetet úgy ellenőrzi előre,
     * hogy published_at értékkel, próba módban hívja. Próba módban a visszaadott modell nincs mentve.
     *
     * @param  array<string, mixed>  $attributes  a ScheduleBlock mezői; a created_by az $actor
     */
    public function addBlock(array $attributes, User $actor, bool $dryRun = false): ScheduleBlock
    {
        return $this->run('block.created', self::scope($attributes['staff_id'] ?? null), $actor, $dryRun,
            fn (): ScheduleBlock => ScheduleBlock::create([...$attributes, 'created_by' => $actor->id]));
    }

    public function deleteBlock(ScheduleBlock $block, User $actor, bool $dryRun = false): void
    {
        // Lekérdezéssel töröl, így elutasításnál és próbánál a modell nem jelzi tévesen töröltnek.
        $this->run('block.deleted', self::scope($block->staff_id), $actor, $dryRun,
            fn (): ScheduleBlock => tap($block, fn () => ScheduleBlock::whereKey($block->id)->delete()));
        $block->exists = $dryRun;
    }

    /**
     * Az összes tervezet sáv közzététele egyszerre (K6).
     *
     * @return int a közzétett sávok száma
     */
    public function publishDrafts(User $actor, bool $dryRun = false): int
    {
        // A zárolás előtt gyűjtött tervezetek kerülnek közzé, így csak a zárolt munkatársaké.
        $drafts = ScheduleBlock::query()->whereNull('published_at')->get(['id', 'staff_id']);
        $staffIds = $drafts->pluck('staff_id')->unique();

        return $this->run('blocks.published', $staffIds->contains(null) ? null : $staffIds->map(intval(...))->values()->all(), $actor, $dryRun,
            fn (): int => ScheduleBlock::query()->whereKey($drafts->modelKeys())->whereNull('published_at')->update(['published_at' => now()]));
    }

    /**
     * A teljes heti nyitvatartás cseréje; a hiányzó vagy null nap zárva.
     *
     * @param  array<int, array{start_time: string, end_time: string}|null>  $hours  [weekday 1–7 => időszak]
     */
    public function saveOpeningHours(array $hours, User $actor, bool $dryRun = false): void
    {
        $this->run('opening_hours.saved', null, $actor, $dryRun, function () use ($hours): void {
            OpeningHour::query()->delete();

            foreach (array_filter($hours) as $weekday => $span) {
                OpeningHour::create(['weekday' => $weekday, 'start_time' => $span['start_time'], 'end_time' => $span['end_time']]);
            }
        });
    }

    /**
     * Új műszakszabály; $replacing esetén a régi törlése és az új felvétele egy lépésben (K7: módosítás törléssel
     * és új felvétellel), így a rövidítés is egyetlen ütközésellenőrzésen megy át.
     *
     * @param  array<string, mixed>  $attributes  a ShiftRule mezői
     */
    public function addShiftRule(array $attributes, User $actor, bool $dryRun = false, ?ShiftRule $replacing = null): ShiftRule
    {
        $staffIds = array_values(array_unique([(int) $attributes['staff_id'], ...($replacing ? [$replacing->staff_id] : [])]));

        return $this->run($replacing ? 'shift_rule.replaced' : 'shift_rule.created', $staffIds, $actor, $dryRun, function () use ($attributes, $replacing): ShiftRule {
            if ($replacing !== null) {
                ShiftRule::whereKey($replacing->id)->delete();
            }

            return ShiftRule::create($attributes);
        });
    }

    public function deleteShiftRule(ShiftRule $rule, User $actor, bool $dryRun = false): void
    {
        $this->run('shift_rule.deleted', [$rule->staff_id], $actor, $dryRun,
            fn (): ShiftRule => tap($rule, fn () => ShiftRule::whereKey($rule->id)->delete()));
        $rule->exists = $dryRun;
    }

    /**
     * Hétváltás módja (K9); rögzített módban a horgony hétfő, az ottani hét páratlan.
     */
    public function setWeekParity(WeekParityMode $mode, ?CarbonImmutable $anchor, User $actor, bool $dryRun = false): ClinicSettings
    {
        return $this->run('week_parity.saved', null, $actor, $dryRun, function () use ($mode, $anchor): ClinicSettings {
            $settings = ClinicSettings::current();
            $settings->fill(['week_parity_mode' => $mode, 'week_parity_anchor' => $anchor])->save();

            return $settings;
        });
    }

    /**
     * Zárolt írási tranzakció a közös sorrendben, ütközésellenőrzés nélkül (a szolgáltatás jogosultjai, fiók inaktiválása).
     * Lejárt zárnál ValidationException a BUSY_MESSAGE szöveggel az $errorKey mezőn.
     *
     * @template T
     *
     * @param  array<int, int>|null  $staffIds  null: globális változás (kizárólagos rendelői zár)
     * @param  Closure(): T  $callback
     * @param  bool  $rollBack  próba: a végén mindig visszagörget
     * @return T
     */
    public function locked(?array $staffIds, Closure $callback, bool $rollBack = false, string $errorKey = 'schedule'): mixed
    {
        $connection = DB::connection();
        $connection->beginTransaction();

        try {
            $connection->statement('SET LOCAL lock_timeout = '.self::LOCK_TIMEOUT_MS);

            if ($staffIds === null) {
                ScheduleLock::clinicExclusive();
            } else {
                ScheduleLock::clinicShared();
                ScheduleLock::staff(...$staffIds);
            }

            $result = $callback();
            $rollBack ? $connection->rollBack() : $connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $connection->rollBack();

            if ($exception instanceof QueryException && $exception->getCode() === '55P03') {
                throw ValidationException::withMessages([$errorKey => self::BUSY_MESSAGE]);
            }

            throw $exception;
        }
    }

    /**
     * Jövőbeli élő vizitek: függő vagy visszaigazolt, ends_at > most.
     *
     * @param  array<int, int>|null  $staffIds  null: minden munkatársé
     * @return Builder<Appointment>
     */
    public function liveAppointments(?array $staffIds): Builder
    {
        return Appointment::query()
            ->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed])
            ->where('ends_at', '>', now()->toIso8601String())
            ->when($staffIds !== null, fn (Builder $query) => $query->whereIn('staff_id', $staffIds));
    }

    /**
     * @template T
     *
     * @param  array<int, int>|null  $staffIds  null: globális
     * @param  Closure(): T  $apply
     * @return T
     */
    private function run(string $action, ?array $staffIds, User $actor, bool $dryRun, Closure $apply): mixed
    {
        $context = ['user_id' => $actor->id, 'staff_ids' => $staffIds];

        try {
            $result = $this->locked($staffIds, function () use ($staffIds, $apply): mixed {
                $appointments = $this->liveAppointments($staffIds)->with(['staff', 'service'])->orderBy('starts_at')->orderBy('id')->get();
                $before = $this->placement->checkAppointments($appointments);
                $result = $apply();
                $after = array_diff_key($this->placement->checkAppointments($appointments), $before);

                if ($after !== []) {
                    throw new ScheduleConflictException($appointments
                        ->filter(fn (Appointment $appointment): bool => isset($after[$appointment->id]))
                        ->map(fn (Appointment $appointment): array => ScheduleConflictException::row($appointment, $after[$appointment->id]))
                        ->values()
                        ->all());
                }

                return $result;
            }, $dryRun);
        } catch (ScheduleConflictException $exception) {
            if (! $dryRun) {
                Log::info("schedule.{$action}_blocked", [...$context, 'appointment_ids' => array_column($exception->conflicts(), 'appointmentId')]);
            }

            throw $exception;
        }

        if (! $dryRun) {
            Log::info("schedule.{$action}", [...$context, 'subject_id' => $result instanceof Model ? $result->getKey() : null]);
        }

        return $result;
    }

    /**
     * @return array<int, int>|null null: teljes rendelős (globális) változás
     */
    private static function scope(mixed $staffId): ?array
    {
        return $staffId === null ? null : [(int) $staffId];
    }
}
