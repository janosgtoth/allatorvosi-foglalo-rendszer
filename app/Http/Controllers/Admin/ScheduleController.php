<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Room;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ScheduleChange;
use App\Domains\Schedule\ScheduleConflictException;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParityCalendar;
use App\Domains\Schedule\WeekParityMode;
use App\Domains\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ScheduleBlockRequest;
use App\Http\Requests\Admin\ShiftRuleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Beosztás: heti minta (nyitvatartás, műszakszabály, hétváltás), dátumos kivételek, szünetek, szabadság, zárás
 * és sávok (KOVETELMENYEK 3.). Minden írás a
 * ScheduleChange útján, ütközésellenőrzéssel; ütközésnél semmi nem változik, és a lista visszajön. Csak a sáv
 * menthető tervezetként, és csak a közzététel után számít (K6). Módosítás nincs, csak törlés és új felvétel (K7).
 * Napló: a ScheduleChange írja, csak azonosítókkal.
 */
class ScheduleController extends Controller
{
    private const WINDOW_KINDS = [ScheduleBlockKind::OnlineWindow, ScheduleBlockKind::InternalWindow];

    private const TIME_RULE = 'regex:/^([01]\d|2[0-3]):[0-5]0$/';

    private const TIME_MESSAGE = 'Tízperces lépésben adja meg, pl. 18:30.';

    public function __construct(private ScheduleChange $schedule) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ScheduleBlock::class);

        $today = CarbonImmutable::now(config('clinic.timezone'))->startOfDay();
        $todayDate = $today->toDateString();
        $settings = ClinicSettings::current();

        // A ma vagy később érvényes bejegyzések, a még futó ismétlődők és minden tervezet.
        $blocks = ScheduleBlock::with(['targetCategory', 'targetService'])
            ->where(fn (Builder $query) => $query
                ->where('ends_on', '>=', $todayDate)
                ->orWhereNull('published_at')
                ->orWhere(fn (Builder $query) => $query->where('recurring', true)
                    ->where(fn (Builder $query) => $query->whereNull('recurring_until')->orWhere('recurring_until', '>=', $todayDate))))
            ->orderBy('starts_on')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        return Inertia::render('Admin/Schedule', [
            'today' => $todayDate,
            'isoWeek' => $today->isoWeek(),
            'parityMode' => $settings->week_parity_mode,
            'parityAnchor' => $settings->week_parity_anchor?->toDateString(),
            'currentParity' => app(WeekParityCalendar::class)->parityOf($today, $settings),
            'staff' => Staff::where('active', true)->orderBy('display_name')->get()->map(fn (Staff $staff): array => [
                'id' => $staff->id,
                'displayName' => $staff->display_name,
            ]),
            'openingHours' => OpeningHour::orderBy('weekday')->get()->map(fn (OpeningHour $hours): array => [
                'weekday' => $hours->weekday,
                'startTime' => self::clock($hours->start_time),
                'endTime' => self::clock($hours->end_time),
            ]),
            'shiftRules' => ShiftRule::where(fn (Builder $query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $todayDate))
                ->orderBy('weekday')
                ->orderBy('start_time')
                ->get()
                ->map(fn (ShiftRule $rule): array => [
                    'id' => $rule->id,
                    'staffId' => $rule->staff_id,
                    'weekday' => $rule->weekday,
                    'parity' => $rule->parity,
                    'startTime' => self::clock($rule->start_time),
                    'endTime' => self::clock($rule->end_time),
                    'validFrom' => $rule->valid_from?->toDateString(),
                    'validUntil' => $rule->valid_until?->toDateString(),
                    'roomId' => $rule->room_id,
                ]),
            'rooms' => Room::orderBy('name')->get(['id', 'name']),
            'blocks' => $blocks->map(self::blockProps(...)),
            // Az elutasított mentés tervezete és ütközéslistája, csak az utána következő betöltésnél.
            'draft' => $request->session()->get('scheduleDraft'),
            'conflicts' => $request->session()->get('scheduleConflicts', []),
            'internalTargets' => [
                ...Category::where('active', true)->orderBy('name')->get()
                    ->map(fn (Category $category): array => ['key' => "category:{$category->id}", 'label' => $category->name]),
                ...Service::whereNull('archived_at')->orderBy('name')->get()
                    ->map(fn (Service $service): array => ['key' => "service:{$service->id}", 'label' => $service->name]),
            ],
        ]);
    }

    public function store(ScheduleBlockRequest $request): RedirectResponse
    {
        $attributes = $request->blockAttributes();
        $window = in_array($attributes['kind'], self::WINDOW_KINDS, true);

        try {
            if ($window) {
                // A tervezet a feloldóban nem számít, ezért próba módban közzétettként ellenőrizzük.
                $this->schedule->addBlock([...$attributes, 'published_at' => now()], $request->user(), dryRun: true);
            }

            $this->schedule->addBlock([...$attributes, 'published_at' => $window ? null : now()], $request->user());
        } catch (ScheduleConflictException $exception) {
            return $this->rejected($exception, 'Nem menthető: a bejegyzés meglévő vizitet takarna.', new ScheduleBlock($attributes));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $window ? 'Mentve tervezetként. A közzétételig a gazdi nem látja.' : 'Mentve, azonnal érvényes.',
        ]);

        return to_route('admin.schedule.index');
    }

    public function destroy(Request $request, ScheduleBlock $block): RedirectResponse
    {
        Gate::authorize('delete', $block);

        // A tervezet a feloldóban nem számít, így a törlése sosem ütközik; az érvényes bejegyzésé igen (K7).
        try {
            $this->schedule->deleteBlock($block, $request->user());
        } catch (ScheduleConflictException $exception) {
            return $this->rejected($exception, 'Nem törölhető: a törlés után meglévő vizit kerülne a beosztáson kívülre.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Törölve: {$block->kind->label()}."]);

        return to_route('admin.schedule.index');
    }

    /**
     * Az összes tervezet sáv közzététele egy tranzakcióban; ütközésnél egyik sem lesz közzétéve.
     */
    public function publish(Request $request): RedirectResponse
    {
        Gate::authorize('publish', ScheduleBlock::class);

        try {
            $count = $this->schedule->publishDrafts($request->user());
        } catch (ScheduleConflictException $exception) {
            return $this->rejected($exception, 'Nem tehető közzé: egy sáv meglévő vizitet takarna. Egyik sáv sem lett közzétéve.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Közzétéve: {$count} bejegyzés. Az online sávok mostantól foglalhatók."]);

        return to_route('admin.schedule.index');
    }

    /**
     * A teljes heti nyitvatartás cseréje; a null nap zárva. Globális: minden munkatárs vizitjét ellenőrzi.
     */
    public function updateOpeningHours(Request $request): RedirectResponse
    {
        // A heti minta a beosztás része, ugyanaz a jog (schedule.manage) kezeli, mint a bejegyzéseket.
        Gate::authorize('create', ScheduleBlock::class);

        $hours = $request->validate([
            'hours' => ['present', 'array:1,2,3,4,5,6,7'],
            'hours.*' => ['nullable', 'array'],
            'hours.*.start_time' => ['exclude_if:hours.*,null', 'required', 'string', self::TIME_RULE],
            'hours.*.end_time' => ['exclude_if:hours.*,null', 'required', 'string', self::TIME_RULE, 'after:hours.*.start_time'],
        ], [
            'hours.*' => 'A nyitvatartás napjai hétfőtől vasárnapig adhatók meg.',
            'hours.*.array' => 'A nyitvatartás napjai hétfőtől vasárnapig adhatók meg.',
            'hours.*.end_time.after' => 'A zárás legyen későbbi a nyitásnál.',
            'hours.*.start_time.*' => self::TIME_MESSAGE,
            'hours.*.end_time.*' => self::TIME_MESSAGE,
        ])['hours'];

        try {
            $this->schedule->saveOpeningHours($hours, $request->user());
        } catch (ScheduleConflictException $exception) {
            return $this->rejected($exception, 'Nem menthető: a nyitvatartás meglévő vizitet szorítana ki.');
        }

        return $this->saved('Nyitvatartás mentve, azonnal érvényes.');
    }

    /**
     * Új műszakszabály, vagy a „replaces” szabály cseréje egy lépésben (K7).
     */
    public function storeShiftRule(ShiftRuleRequest $request): RedirectResponse
    {
        try {
            $this->schedule->addShiftRule($request->ruleAttributes(), $request->user(), replacing: $request->replacedRule());
        } catch (ScheduleConflictException $exception) {
            return $this->rejected($exception, 'Nem menthető: a műszak változása után meglévő vizit kerülne a munkaidőn kívülre.');
        }

        return $this->saved('Műszak mentve, azonnal érvényes.');
    }

    public function destroyShiftRule(Request $request, ShiftRule $rule): RedirectResponse
    {
        Gate::authorize('create', ScheduleBlock::class);

        try {
            $this->schedule->deleteShiftRule($rule, $request->user());
        } catch (ScheduleConflictException $exception) {
            return $this->rejected($exception, 'Nem törölhető: a törlés után meglévő vizit kerülne a munkaidőn kívülre.');
        }

        return $this->saved('Műszak törölve.');
    }

    /**
     * Hétváltás módja (K9): ISO-hét, vagy kéthetes ciklus egy hétfőtől (annak hete páratlan). Globális.
     * A nem hétfői horgonyt a ClinicSettings utasítja el, magyar üzenettel.
     */
    public function updateWeekParity(Request $request): RedirectResponse
    {
        Gate::authorize('create', ScheduleBlock::class);

        $validated = $request->validate([
            'week_parity_mode' => ['required', Rule::enum(WeekParityMode::class)],
            'week_parity_anchor' => ['nullable', 'required_if:week_parity_mode,anchored', 'date_format:Y-m-d'],
        ], [
            'week_parity_mode.*' => 'Válassza ki a hétváltás módját!',
            'week_parity_anchor.required_if' => 'A rögzített hétváltáshoz meg kell adni a kezdő hétfőt.',
            'week_parity_anchor.date_format' => 'Adja meg így: 2027-01-04.',
        ]);
        $mode = WeekParityMode::from($validated['week_parity_mode']);
        $anchor = $mode === WeekParityMode::Anchored ? CarbonImmutable::parse($validated['week_parity_anchor']) : null;

        try {
            $this->schedule->setWeekParity($mode, $anchor, $request->user());
        } catch (ScheduleConflictException $exception) {
            return $this->rejected($exception, 'Nem menthető: a hétváltás után meglévő vizit kerülne a munkaidőn kívülre.');
        }

        return $this->saved('Hétváltás mentve, azonnal érvényes.');
    }

    /**
     * Rendelő felvétele (felhasználói döntés, 2026-12-16): a behívás célállomása, orvoshoz és heti műszakhoz rendelhető.
     */
    public function storeRoom(Request $request): RedirectResponse
    {
        Gate::authorize('create', ScheduleBlock::class);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('rooms', 'name')],
        ], [
            'name.required' => 'Adja meg a rendelő nevét, pl. 2. rendelő!',
            'name.max' => 'A rendelő neve legfeljebb 40 karakter lehet.',
            'name.unique' => 'Ilyen nevű rendelő már van.',
        ]);
        Room::create($validated);

        return $this->saved('Rendelő felvéve.');
    }

    /**
     * Az orvosok alapértelmezéséből és a műszakokból kimarad (nullOnDelete); a korábbi behívások szövege megmarad.
     */
    public function destroyRoom(Room $room): RedirectResponse
    {
        Gate::authorize('create', ScheduleBlock::class);
        $room->delete();

        return $this->saved('Rendelő törölve.');
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.schedule.index');
    }

    private function rejected(ScheduleConflictException $exception, string $message, ?ScheduleBlock $draft = null): RedirectResponse
    {
        return to_route('admin.schedule.index')
            ->with('scheduleConflicts', $exception->conflicts())
            ->with('scheduleDraft', $draft === null ? null : self::blockProps($draft))
            ->withErrors(['schedule' => $message]);
    }

    /**
     * A felület ScheduleBlock alakja: budapesti ISO időpontok; az egész napos bejegyzés vége az utolsó utáni nap éjfele.
     *
     * @return array<string, mixed>
     */
    private static function blockProps(ScheduleBlock $block): array
    {
        $timezone = config('clinic.timezone');
        $day = $block->starts_on->toDateString();
        $target = $block->targetService ?? $block->targetCategory;

        return [
            'id' => $block->id ?? 0,
            'kind' => $block->kind,
            'staffId' => $block->staff_id,
            'startsAt' => CarbonImmutable::parse("{$day} ".($block->start_time ?? '00:00'), $timezone)->toIso8601String(),
            'endsAt' => ($block->end_time === null
                ? CarbonImmutable::parse($block->ends_on->addDay()->toDateString(), $timezone)
                : CarbonImmutable::parse("{$day} {$block->end_time}", $timezone))->toIso8601String(),
            'recurring' => (bool) $block->recurring,
            'published' => $block->published_at !== null,
            'serviceLabel' => $target?->name,
            'targetKey' => match (true) {
                $block->target_service_id !== null => "service:{$block->target_service_id}",
                $block->target_category_id !== null => "category:{$block->target_category_id}",
                default => null,
            },
            'note' => $block->note,
        ];
    }

    /** "16:00:00" → "16:00". */
    private static function clock(string $time): string
    {
        return substr($time, 0, 5);
    }
}
