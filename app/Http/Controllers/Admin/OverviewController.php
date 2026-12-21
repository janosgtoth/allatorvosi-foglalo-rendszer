<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\Interval;
use App\Domains\Staff\Capability;
use App\Domains\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\DayController;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Össznézet (GET /admin/osszesites?nezet=nap|het&datum=&munkatars=&allapot=): csak olvas.
 * A kiválasztott nap munkatársanként (a Naptar/Day sorai), a hét kapacitása percben, és a függő kérelmek naponként.
 * A hét vizitjei egy lekérdezéssel jönnek, a beosztás a munkatársak számától független lekérdezésszámmal.
 * A foglalási adatok (név, panasz) csak annak a munkatársnak a sorában látszanak, akinek a naptárát a felhasználó láthatja.
 */
class OverviewController extends Controller
{
    /** Ezek nem foglalnak időt (StaffDayRows): a kapacitásba nem számítanak. */
    private const RELEASED = [AppointmentStatus::Cancelled, AppointmentStatus::Rejected, AppointmentStatus::Expired];

    public function __invoke(Request $request, DayController $dayRows): Response
    {
        Gate::authorize(Capability::OverviewView->value);

        $request->validate([
            'nezet' => ['nullable', Rule::in(['nap', 'het'])],
            'datum' => ['nullable', 'date_format:Y-m-d'],
            'munkatars' => ['nullable', 'integer', Rule::exists('staff', 'id')->where('active', true)],
            'allapot' => ['nullable', Rule::in(['all', ...array_column(AppointmentStatus::cases(), 'value')])],
        ], [
            'datum.date_format' => 'A dátum formája ÉÉÉÉ-HH-NN.',
            'munkatars.exists' => 'Nincs ilyen aktív munkatárs.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $timezone = config('clinic.timezone');
        $now = CarbonImmutable::now($timezone);
        $date = $request->filled('datum')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('datum')->toString(), $timezone)
            : $now->startOfDay();
        $dateKey = $date->toDateString();
        $weekStart = $date->startOfWeek(CarbonImmutable::MONDAY);
        $isWeek = $request->input('nezet') === 'het';

        $staff = Staff::where('active', true)->orderBy('display_name')->get();
        $shown = $request->filled('munkatars') ? $staff->where('id', $request->integer('munkatars'))->values() : $staff;

        // A hét összes vizitje egyszerre, munkatárs és helyi nap szerint csoportosítva.
        $appointments = Appointment::with(['details', 'service', 'tickets'])
            ->whereIn('staff_id', $shown->modelKeys())
            ->whereBetween('starts_at', [$weekStart->toIso8601String(), $weekStart->addWeek()->subSecond()->toIso8601String()])
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (Appointment $appointment): string => $appointment->staff_id.'|'.$appointment->starts_at->setTimezone($timezone)->toDateString());
        $visitsOf = fn (Staff $member, string $day): Collection => $appointments->get("{$member->id}|{$day}", new Collection);
        $schedules = app(DayScheduleResolver::class)->forStaff($shown, $weekStart, $weekStart->addDays(6));

        $cells = [];
        foreach ($shown as $member) {
            foreach ($schedules[$member->id] as $day => $schedule) {
                $visits = $visitsOf($member, $day)->reject(fn (Appointment $visit): bool => in_array($visit->status, self::RELEASED, true));
                $workingMin = collect($schedule->working)->sum(fn (Interval $interval): int => (int) $interval->start->diffInMinutes($interval->end));
                $bookedMin = (int) $visits->sum('duration_min');
                $cells[] = [
                    'staffId' => $member->id,
                    'date' => $day,
                    'bookedMin' => $bookedMin,
                    'freeMin' => max(0, $workingMin - $bookedMin),
                    'pendingCount' => $visits->where('status', AppointmentStatus::Pending)->count(),
                ];
            }
        }

        $link = fn (CarbonImmutable $target): string => route('admin.overview', [
            ...$request->only(['nezet', 'munkatars', 'allapot']),
            'datum' => $target->toDateString(),
        ]);

        return Inertia::render('Admin/Overview', [
            'view' => $isWeek ? 'week' : 'day',
            'date' => $dateKey,
            'now' => $now->toIso8601String(),
            'staff' => $staff->map(fn (Staff $member): array => ['id' => $member->id, 'displayName' => $member->display_name]),
            'days' => $shown->map(fn (Staff $member): array => [
                'date' => $dateKey,
                'staff' => ['id' => $member->id, 'displayName' => $member->display_name],
                ...$this->withoutDetailsUnless(
                    $user->can('viewCalendar', $member),
                    $dayRows->rows($schedules[$member->id][$dateKey], $visitsOf($member, $dateKey)),
                ),
            ]),
            'week' => [
                'isoWeek' => $weekStart->isoWeek(),
                'dates' => array_map(fn (int $offset): string => $weekStart->addDays($offset)->toDateString(), range(0, 6)),
                'cells' => $cells,
            ],
            'pendingDays' => $this->pendingDays($now),
            'navigation' => [
                'previous' => $link($isWeek ? $date->subWeek() : $date->subDay()),
                'next' => $link($isWeek ? $date->addWeek() : $date->addDay()),
                'today' => $link($now),
            ],
            'initialStatus' => $request->input('allapot', 'all'),
        ]);
    }

    /**
     * Más orvos foglalási adatai (név, kisállat, e-mail, panasz) csak a naptár jogával látszanak (StaffPolicy::viewCalendar).
     *
     * @param  array{shift: ?array{startsAt: string, endsAt: string}, rows: list<array<string, mixed>>}  $day
     * @return array{shift: ?array{startsAt: string, endsAt: string}, rows: list<array<string, mixed>>}
     */
    private function withoutDetailsUnless(bool $canSeeDetails, array $day): array
    {
        if (! $canSeeDetails) {
            $day['rows'] = array_map(function (array $row): array {
                if ($row['kind'] === 'appointment') {
                    $row['appointment']['details'] = null;
                }

                return $row;
            }, $day['rows']);
        }

        return $day;
    }

    /**
     * Az összes munkatárs függő kérelmei naponként, a mai naptól, dátum szerint növekvő.
     *
     * @return array<int, array{date: string, count: int}>
     */
    private function pendingDays(CarbonImmutable $now): array
    {
        return Appointment::where('status', AppointmentStatus::Pending)
            ->where('starts_at', '>=', $now->startOfDay()->toIso8601String())
            ->orderBy('starts_at')
            ->pluck('starts_at')
            ->countBy(fn (CarbonImmutable $startsAt): string => $startsAt->setTimezone(config('clinic.timezone'))->toDateString())
            ->map(fn (int $count, string $date): array => ['date' => $date, 'count' => $count])
            ->values()
            ->all();
    }
}
