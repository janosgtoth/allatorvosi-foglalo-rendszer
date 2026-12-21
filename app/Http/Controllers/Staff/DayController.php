<?php

namespace App\Http\Controllers\Staff;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentSource;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Availability\Slot;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Operations\Device;
use App\Domains\Operations\DeviceProfile;
use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\Room;
use App\Domains\Schedule\ScheduledRoom;
use App\Domains\Schedule\StaffDayRows;
use App\Domains\Schedule\StaffDaySchedule;
use App\Domains\Staff\Capability;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\KioskStatus;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Munkatársi napi nézet (GET /nap?datum=ÉÉÉÉ-HH-NN&munkatars=ID): a Naptar/Day oldal propsai valós adatból.
 * A munkatárs csak a saját naptárát látja, az admin bárkiét. A közös várólistán más orvos
 * előjegyzett jegyéből csak a kód és a mód látszik.
 */
class DayController extends Controller
{
    public function __invoke(Request $request, ScheduledRoom $scheduledRoom): Response
    {
        $request->validate([
            'datum' => ['nullable', 'date_format:Y-m-d'],
            'munkatars' => ['nullable', 'integer'],
        ], [
            'datum.date_format' => 'A dátum formája ÉÉÉÉ-HH-NN.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $timezone = config('clinic.timezone');
        $now = CarbonImmutable::now($timezone);
        $date = $request->filled('datum')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('datum')->toString(), $timezone)
            : $now->startOfDay();
        $canSeeAll = $user->hasPermissionTo(Capability::AppointmentsManageAny);

        $staff = $request->filled('munkatars')
            ? Staff::findOrFail($request->integer('munkatars'))
            // A nem rendelő admin (inaktív, csak behíváshoz kapott profil) az első rendelő naptárát látja.
            : ($canSeeAll && ! $user->staff?->active ? Staff::where('active', true)->orderBy('display_name')->first() : $user->staff);

        if ($staff !== null) {
            Gate::authorize('viewCalendar', $staff);
        }

        return Inertia::render('Naptar/Day', [
            'day' => [
                'date' => $date->toDateString(),
                'staff' => ['id' => $staff->id ?? 0, 'displayName' => $staff->display_name ?? $user->name],
                ...($staff ? $this->schedule($staff, $date) : ['shift' => null, 'rows' => []]),
            ],
            'today' => $now->toDateString(),
            'now' => $now->toIso8601String(),
            'queue' => $user->hasPermissionTo(Capability::WaitingRoomManage) ? $this->queue($user, $now) : [],
            // A behívó figyelmeztetése (10); az „online” döntés a kliensé, az Eszközök oldal küszöbével.
            'displayStatus' => fn (): ?array => $user->hasPermissionTo(Capability::WaitingRoomManage) ? $this->displayStatus() : null,
            // A nehéz propok closure-ök: a részleges újraolvasás csak a kérteket számolja.
            'pendingDays' => fn (): array => $staff ? $this->pendingDays($staff, $now) : [],
            'bookingServices' => fn (): array => $staff ? $this->bookingServices($staff) : [],
            // A kézi foglalás előre kiválasztott vizittípusa (Admin › Fiókok); a kliens csak a kínálatban lévőt veszi.
            'defaultServiceId' => $staff?->default_service_id,
            'bookingOptions' => fn (): object => $staff ? $this->bookingOptions($staff, $date) : (object) [],
            // Naptár mód (08): az admin minden rendelő oszlopát kapja a foglalási kínálattal; a munkatárs csak a saját `day`-ét.
            // shortcut: az admin listanézetben is megkapja (rendelőnként néhány orvos); sok orvosnál Inertia::optional, kérésre töltve.
            'calendar' => fn (): ?array => $canSeeAll
                ? Staff::where('active', true)->orderBy('display_name')->get()
                    ->map(fn (Staff $member): array => [
                        'day' => [
                            'date' => $date->toDateString(),
                            'staff' => ['id' => $member->id, 'displayName' => $member->display_name],
                            ...$this->schedule($member, $date),
                        ],
                        'bookingServices' => $this->bookingServices($member),
                        'defaultServiceId' => $member->default_service_id,
                        'bookingOptions' => $this->bookingOptions($member, $date),
                    ])->all()
                : null,
            'defaultDestination' => fn (): ?string => $user->staff ? $this->defaultDestination($user->staff, $now, $scheduledRoom) : null,
            // A célállomás választéka (Admin › Beosztás › Rendelők); üresen a felület szabad szöveget kér.
            'rooms' => fn (): array => Room::orderBy('name')->pluck('name')->all(),
            'issuing' => KioskStatus::settings(),
            'connection' => 'online',
            'initialExpandedId' => $request->session()->get('expandedAppointmentId'),
            'staffOptions' => fn (): ?Collection => $canSeeAll
                ? Staff::where('active', true)->orderBy('display_name')->get()
                    ->map(fn (Staff $option): array => ['id' => $option->id, 'displayName' => $option->display_name])
                : null,
        ]);
    }

    /**
     * A munkatárs műszakja és napi sorai: a vizitek a foglalási adatokkal, a beosztás sorai (StaffDayRows) közéjük
     * fésülve kezdés szerint (a hívó már jogosult a naptárra).
     *
     * @return array{shift: ?array{startsAt: string, endsAt: string}, rows: list<array<string, mixed>>}
     */
    private function schedule(Staff $staff, CarbonImmutable $date): array
    {
        $appointments = Appointment::with(['details', 'service', 'tickets'])
            ->where('staff_id', $staff->id)
            ->where('starts_at', '>=', $date->toIso8601String())
            ->where('starts_at', '<', $date->addDay()->toIso8601String())
            ->orderBy('starts_at')
            ->get();

        return $this->rows(app(DayScheduleResolver::class)->day($staff, $date), $appointments);
    }

    /**
     * Egy munkatárs napjának műszakja és sorai előre betöltött beosztásból és vizitekből (details, service, tickets).
     * Az Admin › Össznézet (OverviewController) is ezt hívja, hogy a sorok alakja azonos legyen.
     *
     * @param  Collection<int, Appointment>  $appointments  a munkatárs aznapi vizitjei kezdés szerint
     * @return array{shift: ?array{startsAt: string, endsAt: string}, rows: list<array<string, mixed>>}
     */
    public function rows(StaffDaySchedule $schedule, Collection $appointments): array
    {
        $day = app(StaffDayRows::class)->build($schedule, $appointments);

        return [
            'shift' => $day['shift'],
            'rows' => StaffDayRows::sortByStart([
                ...$day['rows'],
                ...$appointments->map(fn (Appointment $appointment): array => [
                    'kind' => 'appointment',
                    'appointment' => $this->appointment($appointment),
                ]),
            ]),
        ];
    }

    /**
     * A jóváhagyásra váró kérelmek külön listája a mai naptól (felhasználói kérés, 2026-12-16), a sáv „jóváhagyásra vár”
     * chipjéről. A munkatárs a sajátjait látja; az admin `munkatars` nélkül minden orvosét.
     */
    public function pending(Request $request): Response
    {
        $request->validate(['munkatars' => ['nullable', 'integer']]);

        /** @var User $user */
        $user = $request->user();
        $now = CarbonImmutable::now(config('clinic.timezone'));
        $canSeeAll = $user->hasPermissionTo(Capability::AppointmentsManageAny);
        $staff = $request->filled('munkatars') ? Staff::findOrFail($request->integer('munkatars')) : ($canSeeAll ? null : $user->staff);

        if ($staff !== null) {
            Gate::authorize('viewCalendar', $staff);
        }

        $appointments = $staff === null && ! $canSeeAll ? collect() : Appointment::with(['details', 'service', 'tickets', 'staff'])
            ->where('status', AppointmentStatus::Pending)
            ->where('starts_at', '>=', $now->startOfDay()->toIso8601String())
            ->when($staff !== null, fn ($query) => $query->where('staff_id', $staff?->id))
            ->orderBy('starts_at')
            ->get();

        return Inertia::render('Naptar/Pending', [
            'appointments' => $appointments->map(fn (Appointment $appointment): array => [
                ...$this->appointment($appointment),
                'staffName' => $appointment->staff->display_name,
                'requestedAt' => $this->local(CarbonImmutable::parse($appointment->created_at)),
            ])->values()->all(),
            // null: az admin minden orvos kérelmét látja.
            'staff' => $staff ? ['id' => $staff->id, 'displayName' => $staff->display_name] : null,
            'now' => $now->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function appointment(Appointment $appointment): array
    {
        $ticket = $appointment->tickets->where('status', '!=', TicketStatus::Void)->sortByDesc('id')->first();
        $details = $appointment->details;

        return [
            'id' => $appointment->id,
            'publicId' => $appointment->public_id,
            'staffId' => $appointment->staff_id,
            'serviceId' => $appointment->service_id,
            'serviceName' => $appointment->service_name,
            'durationMin' => $appointment->duration_min,
            'startsAt' => $this->local($appointment->starts_at),
            'endsAt' => $this->local($appointment->ends_at),
            'status' => $appointment->status,
            'source' => $appointment->source,
            'approvalMode' => $appointment->service->approval_mode,
            // Az anonimizált foglalásnál a név, a kisállatnév és az e-mail null.
            'details' => $details ? [
                'ownerName' => $details->owner_name,
                'petName' => $details->pet_name,
                'returning' => $details->returning,
                'species' => $details->species,
                'email' => $details->email,
                'note' => $details->optional_note,
            ] : null,
            'ticket' => $ticket ? [
                'code' => $ticket->code,
                'status' => $ticket->status,
                'arrivedAt' => $ticket->arrived_at ? $this->local($ticket->arrived_at) : null,
            ] : null,
        ];
    }

    /**
     * A mai közös várólista. A tervezett kezdés csak annak látszik, aki a vizitet is láthatja.
     *
     * @return array<int, array<string, mixed>>
     */
    private function queue(User $user, CarbonImmutable $now): array
    {
        $ownStaffId = $user->staff?->id;

        return Ticket::with(['appointment.details', 'latestCall'])
            ->where('service_date', $now->toDateString())
            ->whereIn('status', [TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving])
            ->orderBy('arrived_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Ticket $ticket): array => [
                ...$this->callByName($ticket, $user),
                'id' => $ticket->id,
                'code' => $ticket->code,
                'source' => $ticket->source,
                'status' => $ticket->status,
                'waitingSince' => $this->local($ticket->arrived_at ?? CarbonImmutable::parse($ticket->created_at)),
                'plannedStart' => $ticket->appointment && $user->can('view', $ticket->appointment)
                    ? $this->local($ticket->appointment->starts_at)
                    : null,
                // A TicketActions szabálya: behívott jegyet csak a hívásgazda kezel; várakozónál az előjegyzés orvosáé.
                'isOwn' => $ownStaffId !== null && ($ticket->status === TicketStatus::Waiting
                    ? $ticket->appointment?->staff_id === $ownStaffId
                    : $ticket->assigned_staff_id === $ownStaffId),
                // Visszatett (waiting) jegynél a régi hívás célállomása már nem érvényes.
                'destination' => $ticket->status === TicketStatus::Waiting ? null : $ticket->latestCall?->destination,
                // A QR-jegy panasza és faja csak itt, a személyzetnek látszik (ADR-0001, 05/09).
                ...($ticket->source === TicketSource::Qr ? ['complaint' => $ticket->complaint, 'species' => $ticket->species] : []),
            ])
            ->all();
    }

    /**
     * A behívás célállomásának alapértéke (felhasználói döntés, 2026-12-16): ha az orvos a mostani műszakjában már más
     * rendelőbe hívott, az marad; különben a beosztás szerinti rendelő, végül az alapértelmezett rendelője (ScheduledRoom).
     */
    private function defaultDestination(Staff $staff, CarbonImmutable $now, ScheduledRoom $scheduledRoom): ?string
    {
        $rule = $scheduledRoom->currentRule($staff, $now);
        $since = $rule ? $now->setTimeFromTimeString($rule->start_time) : $now->startOfDay();
        $changed = CallEvent::where('staff_id', $staff->id)
            ->where('called_at', '>=', $since->toIso8601String())
            ->whereNotNull('destination')
            ->orderByDesc('sequence')
            ->value('destination');

        return $changed ?? $rule->room->name ?? $staff->defaultRoom?->name;
    }

    /**
     * Belső foglalásnál a gazdi a kódot csak e-mailben kaphatta meg, ezért a behívó név szerint szólítja (felhasználói döntés,
     * 2026-12-16). Csak annak, aki a vizitet is láthatja; a kijelzőre név soha nem kerül.
     *
     * @return array{callByName?: array{ownerName: ?string, petName: ?string, codeSent: bool}}
     */
    private function callByName(Ticket $ticket, User $user): array
    {
        $appointment = $ticket->appointment;

        if ($appointment?->source !== AppointmentSource::Staff || $appointment->details === null || ! $user->can('view', $appointment)) {
            return [];
        }

        return ['callByName' => [
            'ownerName' => $appointment->details->owner_name,
            'petName' => $appointment->details->pet_name,
            'codeSent' => $appointment->details->email !== null,
        ]];
    }

    /**
     * A munkatárs függő kérelmei naponként, a mai naptól.
     *
     * @return array<int, array{date: string, count: int}>
     */
    private function pendingDays(Staff $staff, CarbonImmutable $now): array
    {
        return Appointment::where('staff_id', $staff->id)
            ->where('status', AppointmentStatus::Pending)
            ->where('starts_at', '>=', $now->startOfDay()->toIso8601String())
            ->orderBy('starts_at')
            ->pluck('starts_at')
            ->countBy(fn (CarbonImmutable $startsAt): string => $startsAt->setTimezone(config('clinic.timezone'))->toDateString())
            ->map(fn (int $count, string $date): array => ['date' => $date, 'count' => $count])
            ->values()
            ->all();
    }

    /**
     * A munkatárs által a személyzeti csatornán foglalható szolgáltatások a Szolgáltatások oldal sorrendjében (BookableCatalog).
     *
     * @return array<int, array<string, mixed>>
     */
    private function bookingServices(Staff $staff): array
    {
        return app(BookableCatalog::class)->staffServicesInCatalogOrder($staff)->load('category')
            ->map(fn (Service $service): array => [
                'kind' => 'service',
                'id' => $service->id,
                'name' => $service->name,
                'durationMin' => $service->duration_min,
                'visibility' => $service->visibility,
                'approvalMode' => $service->approval_mode,
                'staffIds' => $service->staff->modelKeys(),
                'active' => true,
                'description' => $service->description,
                // Az új időpont ablak kategóriaválasztója (09).
                'category' => ['id' => $service->category->id, 'name' => $service->category->name],
            ])
            ->all();
    }

    /**
     * A munkatárs szabad kezdései szolgáltatásonként (SlotFinder, személyzeti csatorna).
     */
    private function bookingOptions(Staff $staff, CarbonImmutable $date): object
    {
        return (object) array_map(
            fn (array $slots): array => array_map(fn (Slot $slot): array => $slot->toArray(), $slots),
            app(SlotFinder::class)->staffDayOptions($staff, $date, app(BookableCatalog::class)->bookableServices(Channel::Staff, $staff)),
        );
    }

    /**
     * A várótermi kijelző: van-e párosított, vissza nem vont kijelző, és mikor jelentkezett (profilonként egy élő eszköz lehet).
     *
     * @return array{paired: bool, lastSeenAt: ?string}
     */
    private function displayStatus(): array
    {
        $display = Device::where('profile', DeviceProfile::Display)
            ->whereNotNull('paired_at')
            ->whereNull('revoked_at')
            ->first();

        return [
            'paired' => $display !== null,
            'lastSeenAt' => $display?->last_seen_at ? $this->local($display->last_seen_at) : null,
        ];
    }

    private function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(config('clinic.timezone'))->toIso8601String();
    }
}
