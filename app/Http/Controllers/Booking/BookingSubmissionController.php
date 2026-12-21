<?php

namespace App\Http\Controllers\Booking;

use App\Domains\Appointments\Actions\BookAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\BookingRequest;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\RecordArrival;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A gazdi adatlapja, összesítője, beküldése és eredménye (ATVETEL 04, 09-es jegy). A foglalás a munkamenet
 * `booking.draft` vázlatában halad: a kliens csak az adatlapot és a beküldési kulcsot küldi, időpontot vagy
 * szolgáltatást nem, és az eredményt (a kódot) csak az a böngésző látja, amelyik foglalt.
 */
class BookingSubmissionController extends Controller
{
    private const DRAFT = 'booking.draft';

    /** Az adatlap mezői: a felület neve → a BookingDetails oszlopa. */
    private const FIELDS = [
        'ownerName' => 'owner_name',
        'petName' => 'pet_name',
        'returning' => 'returning',
        'species' => 'species',
        'email' => 'email',
        'note' => 'optional_note',
    ];

    public function __construct(private BookableCatalog $catalog) {}

    /**
     * booking.details: GET /foglalas/adatok (?szolgaltatas=&munkatars=&kezdes=<ISO>&mod=barki)
     * A választást a vázlatba írja, majd paraméter nélkül tér vissza ide.
     */
    public function details(Request $request): Response|RedirectResponse
    {
        if ($request->hasAny(['szolgaltatas', 'munkatars', 'kezdes'])) {
            return $this->startDraft($request);
        }

        $draft = $request->session()->get(self::DRAFT);

        if ($draft === null) {
            return to_route('home');
        }

        $details = $draft['details'];

        return Inertia::render('Gazdi/Details', [
            'picks' => $this->picks($draft),
            'details' => $details === null ? null : [
                ...$details,
                'ownerName' => $details['ownerName'] ?? '',
                'petName' => $details['petName'] ?? '',
                'email' => $details['email'] ?? '',
                'note' => $details['note'] ?? '',
            ],
            'submitUrl' => route('booking.details.store'),
            'backHref' => $this->slotsHref($draft),
        ]);
    }

    /**
     * booking.details.store: POST /foglalas/adatok
     */
    public function storeDetails(Request $request): RedirectResponse
    {
        $draft = $request->session()->get(self::DRAFT);

        if ($draft === null) {
            return to_route('home');
        }

        $input = [];
        foreach (self::FIELDS as $field => $column) {
            $input[$column] = $request->input($field);
        }

        $validator = Validator::make($input, BookingDetails::rules($input, online: true));

        if ($validator->fails()) {
            // A hibák a felület mezőneveire kerülnek, hogy az adatlap a saját mezője alatt mutassa őket.
            throw ValidationException::withMessages(collect($validator->errors()->messages())
                ->mapWithKeys(fn (array $messages, string $column): array => [array_search($column, self::FIELDS, true) => $messages])
                ->all())->redirectTo(route('booking.details'));
        }

        $validated = $validator->validated();
        $service = Service::query()->findOrFail((int) $draft['serviceId']);

        $request->session()->put(self::DRAFT, [
            ...$draft,
            'details' => array_map(fn (string $column): mixed => $column === 'returning' ? (bool) $validated[$column] : $validated[$column] ?? null, self::FIELDS),
            'submissionKey' => (string) Str::uuid(),
            // Az összesítő ezt mutatja; ha a beküldésig megváltozik, a 03 ütközésként utasítja el.
            'expectedDurationMin' => $service->duration_min,
            'expectedApprovalMode' => $service->approval_mode->value,
        ]);

        return to_route('booking.summary');
    }

    /**
     * booking.summary: GET /foglalas/osszesites
     */
    public function summary(Request $request): Response|RedirectResponse
    {
        $draft = $request->session()->get(self::DRAFT);

        if ($draft === null) {
            return to_route('home');
        }

        if ($draft['appointmentId'] !== null) {
            return to_route('booking.result');
        }

        if ($draft['submissionKey'] === null) {
            return to_route('booking.details');
        }

        $startsAt = CarbonImmutable::parse($draft['startsAt']);

        return Inertia::render('Gazdi/Summary', [
            'visit' => [
                'serviceName' => Service::query()->findOrFail((int) $draft['serviceId'])->name,
                'durationMin' => $draft['expectedDurationMin'],
                'approvalMode' => $draft['expectedApprovalMode'],
                'staffName' => Staff::query()->findOrFail((int) $draft['staffId'])->display_name,
                'startsAt' => $this->local($startsAt),
                'endsAt' => $this->local($startsAt->addMinutes($draft['expectedDurationMin'])),
            ],
            'details' => $draft['details'],
            'submitUrl' => route('booking.store'),
            'submissionKey' => $draft['submissionKey'],
            'editSlotHref' => $this->slotsHref($draft),
            'editDetailsHref' => route('booking.details'),
            'backHref' => route('booking.details'),
        ]);
    }

    /**
     * booking.store: POST /foglalasok (törzs: {submissionKey})
     */
    public function store(Request $request, BookAppointment $bookAppointment): RedirectResponse
    {
        $draft = $request->session()->get(self::DRAFT);

        if ($draft === null) {
            return to_route('home');
        }

        // A kulcs uuid oszlopba kerül: a formátumot itt kell ellenőrizni, különben a PostgreSQL hibát adna.
        $key = $request->input('submissionKey');
        if (Validator::make(['key' => $key], ['key' => ['required', 'uuid']])->fails() || $key !== $draft['submissionKey']) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Az összesítő közben megváltozott. Kérjük, ellenőrizze újra.']);

            return to_route('booking.summary');
        }

        if ($draft['appointmentId'] !== null) {
            return to_route('booking.result', [], 303);
        }

        try {
            $appointment = $bookAppointment->handle(new BookingRequest(
                service: Service::query()->findOrFail((int) $draft['serviceId']),
                staff: Staff::query()->findOrFail((int) $draft['staffId']),
                startsAt: CarbonImmutable::parse($draft['startsAt']),
                details: array_combine(self::FIELDS, $draft['details']),
                channel: Channel::Public,
                requestKey: $key,
                expectedDurationMin: $draft['expectedDurationMin'],
                expectedApprovalMode: ApprovalMode::from($draft['expectedApprovalMode']),
            ));
        } catch (SlotUnavailable $exception) {
            $request->session()->put(self::DRAFT.'.submissionKey', null);

            return redirect($this->slotsHref($draft))->with('conflict', $exception->getMessage());
        } catch (ValidationException) {
            // A 02 assertBookable-je: közben archivált szolgáltatás vagy letiltott ág.
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Ez a vizittípus most nem foglalható.']);

            return to_route('booking.summary');
        }

        $request->session()->put(self::DRAFT.'.appointmentId', $appointment->id);

        return to_route('booking.result', [], 303);
    }

    /**
     * booking.result: GET /foglalas/eredmeny. Csak a saját vázlat vizitjét mutatja; `?kezdolap` törli a vázlatot.
     */
    public function result(Request $request): Response|RedirectResponse
    {
        $appointmentId = $request->session()->get(self::DRAFT.'.appointmentId');

        if ($appointmentId === null || $request->has('kezdolap')) {
            $request->session()->forget(self::DRAFT);

            return to_route('home');
        }

        $appointment = Appointment::with(['staff', 'service', 'details'])->findOrFail((int) $appointmentId);
        $ticket = RecordArrival::liveTicket($appointment);

        return Inertia::render('Gazdi/Result', [
            'appointment' => [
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
                // A panasz a gazdinak szóló válaszba sem kerül.
                'details' => $appointment->details ? [
                    'ownerName' => null,
                    'petName' => $appointment->details->pet_name,
                    'returning' => $appointment->details->returning,
                    'species' => $appointment->details->species,
                    'email' => $appointment->details->email,
                    'note' => null,
                ] : null,
                'ticket' => $ticket ? [
                    'code' => $ticket->code,
                    'status' => $ticket->status,
                    'arrivedAt' => $ticket->arrived_at ? $this->local($ticket->arrived_at) : null,
                ] : null,
            ],
            'staff' => ['id' => $appointment->staff_id, 'displayName' => $appointment->staff->display_name],
            'homeHref' => route('booking.result', ['kezdolap' => 1]),
        ]);
    }

    /**
     * Új vázlat a 08 hivatkozásából: a szolgáltatás nyilvánosan foglalható, a munkatárs alkalmas, a kezdés dátum; különben 404.
     * Azonos szolgáltatásnál a már beírt adatlap megmarad.
     */
    private function startDraft(Request $request): RedirectResponse
    {
        $service = $this->catalog->bookableServices(Channel::Public)->find(filter_var($request->query('szolgaltatas'), FILTER_VALIDATE_INT) ?: 0);
        $staff = $service?->staff->find(filter_var($request->query('munkatars'), FILTER_VALIDATE_INT) ?: 0);
        abort_if($staff === null || Validator::make($request->query(), ['kezdes' => ['required', 'string', 'date']])->fails(), 404);

        $previous = $request->session()->get(self::DRAFT);
        $request->session()->put(self::DRAFT, [
            'serviceId' => $service->id,
            'staffId' => $staff->id,
            // A 08 „Bárki” listája és legkorábbi találata `mod=barki`-t ad: ütközéskor oda megy vissza; más érték a munkatárs listája.
            'staffMode' => $request->query('mod') === 'barki' ? 'barki' : (string) $staff->id,
            'startsAt' => CarbonImmutable::parse($request->query('kezdes'))->toIso8601String(),
            'details' => ($previous['serviceId'] ?? null) === $service->id ? $previous['details'] : null,
            'submissionKey' => null,
            'expectedDurationMin' => null,
            'expectedApprovalMode' => null,
            'appointmentId' => null,
        ]);

        return to_route('booking.details');
    }

    /**
     * Az eddigi választás a lap tetején: vizit, időpont, munkatárs.
     *
     * @param  array<string, mixed>  $draft
     * @return list<array<string, mixed>>
     */
    private function picks(array $draft): array
    {
        $service = Service::query()->findOrFail((int) $draft['serviceId']);
        $startsAt = CarbonImmutable::parse($draft['startsAt']);

        return [
            BookingCatalogController::visitLine(['name' => $service->name, 'durationMin' => $service->duration_min]),
            ['label' => 'Időpont', 'startsAt' => $this->local($startsAt), 'endsAt' => $this->local($startsAt->addMinutes($service->duration_min))],
            ['label' => 'Munkatárs', 'value' => Staff::query()->findOrFail((int) $draft['staffId'])->display_name],
        ];
    }

    /**
     * A vázlat időpontlistája: ugyanaz a szolgáltatás, munkatársmód és nap.
     *
     * @param  array<string, mixed>  $draft
     */
    private function slotsHref(array $draft): string
    {
        return route('booking.slots', [
            'szolgaltatas' => $draft['serviceId'],
            'munkatars' => $draft['staffMode'],
            'nap' => CarbonImmutable::parse($draft['startsAt'])->setTimezone(config('clinic.timezone'))->toDateString(),
        ]);
    }

    private function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(config('clinic.timezone'))->toIso8601String();
    }
}
