<?php

namespace App\Http\Controllers\Staff;

use App\Domains\Appointments\Actions\ApproveAppointment;
use App\Domains\Appointments\Actions\BookAppointment;
use App\Domains\Appointments\Actions\CancelAppointment;
use App\Domains\Appointments\Actions\MarkNoShow;
use App\Domains\Appointments\Actions\RejectAppointment;
use App\Domains\Appointments\Actions\RescheduleAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingRequest;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Availability\Slot;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Capability;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\ArrivalChannel;
use App\Domains\WaitingRoom\RecordArrival;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Egy vizit részletei és műveletei. Más orvos vizitjére 404 (AppointmentPolicy).
 */
class AppointmentController extends Controller
{
    /** A „Legkorábbi szabad időpontok” (09): ennyi találat, ennyi napig előre. */
    private const EARLIEST_LIMIT = 5;

    private const EARLIEST_DAYS = 60;

    /**
     * Mélylink: a vizit napjára visz, megnyitott részletekkel.
     */
    public function show(Request $request, Appointment $appointment): RedirectResponse
    {
        Gate::authorize('view', $appointment);

        /** @var User $user */
        $user = $request->user();

        return to_route('staff.day', array_filter([
            'datum' => $appointment->starts_at->setTimezone(config('clinic.timezone'))->toDateString(),
            'munkatars' => $user->staff?->id === $appointment->staff_id ? null : $appointment->staff_id,
        ]))->with('expandedAppointmentId', $appointment->id);
    }

    /**
     * Állapotváltás a zárt műveletlistából (MUSZAKI-TERV 4.). Siker és hiba is magyar toastként jön vissza;
     * hibánál semmi nem íródik. A toast és a napló nem hordoz gazdi- vagy kisállatadatot.
     */
    public function perform(Request $request, Appointment $appointment, string $action): RedirectResponse
    {
        Gate::authorize('update', $appointment);

        /** @var User $user */
        $user = $request->user();

        try {
            match ($action) {
                'elfogadas' => app(ApproveAppointment::class)->handle($appointment, $user),
                'elutasitas' => app(RejectAppointment::class)->handle($appointment, $user),
                'lemondas' => app(CancelAppointment::class)->handle($appointment, $user),
                'erkeztetes' => app(RecordArrival::class)->handle($appointment, ArrivalChannel::Staff),
                'nem-jelent-meg' => app(MarkNoShow::class)->handle($appointment, $user),
                'atfoglalas' => $this->reschedule($request, $appointment, $user),
                default => abort(404), // az útvonal már szűri a zárt listát
            };
            $message = match ($action) {
                'elfogadas' => $appointment->details?->email !== null ? 'Elfogadva. A gazdi visszaigazoló e-mailt kap.' : 'Elfogadva.',
                'atfoglalas' => $appointment->details?->email !== null ? 'Átfoglalva. A gazdi e-mailt kap az új időponttal.' : 'Átfoglalva.',
                'elutasitas' => 'Elutasítva.',
                'lemondas' => 'Lemondva.',
                'erkeztetes' => 'Érkeztetve.',
                'nem-jelent-meg' => 'Rögzítve: nem jelent meg.',
            };
            $toast = ['type' => 'success', 'message' => $message];
            Log::info('appointment.action', ['action' => $action, 'appointment_id' => $appointment->id, 'actor_user_id' => $user->id]);
        } catch (ValidationException $exception) {
            $toast = ['type' => 'error', 'message' => $exception->validator->errors()->first()];
        } catch (SlotUnavailable $exception) {
            // A műveletek zárlejárata (55P03) a foglalás szövegét hozná; itt a művelethez illő szöveg kell.
            // Az átfoglalás foglalt kezdésénél viszont a 03 üzenete a helyes.
            $toast = ['type' => 'error', 'message' => match (true) {
                in_array($action, ['elfogadas', 'elutasitas'], true) => 'A kérelmet most nem lehet elbírálni, mert közben foglalás történik. Próbálja újra!',
                $action === 'atfoglalas' && $exception->getPrevious()?->getCode() !== '55P03' => $exception->getMessage(),
                default => 'A vizitet most nem lehet módosítani, mert közben más módosítás történik. Próbálja újra!',
            }];
        }

        Inertia::flash('toast', $toast);

        return back(fallback: route('staff.day'))->with('expandedAppointmentId', $appointment->id);
    }

    /**
     * staff.bookings.store: kézi foglalás a napi nézetből (KOVETELMENYEK 4.5). Mindig visszaigazolt, az e-mail nem
     * kötelező. Hiba esetén Inertia-hiba (a kliens toastként mutatja, és a párbeszédablak nyitva marad).
     */
    public function store(Request $request, BookAppointment $bookAppointment): RedirectResponse
    {
        // A kulcs uuid oszlopba kerül: a formátumot itt kell ellenőrizni, különben a PostgreSQL hibát adna.
        $validated = $request->validate([
            'serviceId' => ['required', 'integer'],
            'staffId' => ['required', 'integer'],
            'startsAt' => ['required', 'date'],
            // A napi nézet naptárából (08): egyéni vég, 5 perces lépésben; nélküle a szolgáltatás hossza számít.
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'requestKey' => ['required', 'uuid'],
            'details' => ['required', 'array'],
        ], [
            'endsAt.after' => 'A vizit vége a kezdés után legyen.',
        ]);
        $staff = Staff::findOrFail((int) $validated['staffId']);
        Gate::authorize('book', $staff);
        $startsAt = CarbonImmutable::parse($validated['startsAt']);
        $seconds = isset($validated['endsAt']) ? (int) $startsAt->diffInSeconds(CarbonImmutable::parse($validated['endsAt'])) : null;

        if ($seconds !== null && $seconds % 300 !== 0) {
            throw ValidationException::withMessages(['endsAt' => 'A vizit hossza 5 perces lépésben adható meg.']);
        }

        /** @var User $user */
        $user = $request->user();

        try {
            $appointment = $bookAppointment->handle(new BookingRequest(
                service: Service::findOrFail((int) $validated['serviceId']),
                staff: $staff,
                startsAt: $startsAt,
                details: [
                    'owner_name' => $request->input('details.ownerName'),
                    'pet_name' => $request->input('details.petName'),
                    'returning' => $request->input('details.returning'),
                    'species' => $request->input('details.species'),
                    'email' => $request->input('details.email'),
                    'optional_note' => $request->input('details.note'),
                ],
                channel: Channel::Staff,
                requestKey: $validated['requestKey'],
                actor: $user,
                durationMin: $seconds === null ? null : intdiv($seconds, 60),
            ));
        } catch (SlotUnavailable $exception) {
            throw ValidationException::withMessages(['booking' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foglalás rögzítve.']);

        return back(fallback: route('staff.day'))->with('expandedAppointmentId', $appointment->id);
    }

    /**
     * staff.bookings.earliest: az új időpont ablak „Legkorábbi szabad időpontok” része (09), a mai naptól EARLIEST_DAYS napig.
     * A személyzeti csatorna szabályai (SlotFinder::staffStarts): belső sáv is, előzetes határ nélkül. Az orvos csak a
     * saját naptárát kérheti (StaffPolicy::book, különben 404). Csak időpontok és azonosítók, más vizit adata nem.
     */
    public function earliest(Request $request, SlotFinder $slotFinder): JsonResponse
    {
        $validated = $request->validate([
            'szolgaltatas' => ['required', 'integer'],
            'munkatars' => ['required', 'integer'],
        ]);
        $staff = Staff::findOrFail((int) $validated['munkatars']);
        Gate::authorize('book', $staff);
        $slots = $slotFinder->earliestStaff(Service::findOrFail((int) $validated['szolgaltatas']), $staff, self::EARLIEST_LIMIT, self::EARLIEST_DAYS);

        return response()->json([
            'days' => self::EARLIEST_DAYS,
            'slots' => array_map(fn (Slot $slot): array => $slot->toArray(), $slots),
        ]);
    }

    /**
     * staff.appointments.reschedule-options: az átfoglalás szabad kezdései egy napra. A vizit saját régi ideje szabad.
     * A munkatársat csak admin választhatja (03 K5). Csak időpontok és azonosítók, más vizit adata nem.
     */
    public function rescheduleOptions(Request $request, Appointment $appointment, SlotFinder $slotFinder): JsonResponse
    {
        Gate::authorize('update', $appointment);

        $request->validate([
            'nap' => ['nullable', 'date_format:Y-m-d'],
            'munkatars' => ['nullable', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $timezone = config('clinic.timezone');
        $staff = $request->filled('munkatars') && $user->hasPermissionTo(Capability::AppointmentsManageAny)
            ? Staff::findOrFail($request->integer('munkatars'))
            : $appointment->staff;
        $date = $request->filled('nap')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('nap')->toString(), $timezone)
            : $appointment->starts_at->setTimezone($timezone)->startOfDay();
        // A SlotFinder dönt a jogosultságról: saját munkatársnál az archivált szolgáltatás is áttehető (02 K1).
        $slots = $slotFinder->staffStarts($appointment->service, $staff, $date, ignore: $appointment);

        return response()->json([
            'date' => $date->toDateString(),
            'staffId' => $staff->id,
            'slots' => array_map(fn (Slot $slot): array => $slot->toArray(), $slots),
        ]);
    }

    /**
     * Az átfoglalás (perform `atfoglalas`): munkatárs csak a saját munkatársát adhatja meg, admin bárkit (03 K5).
     *
     * @throws ValidationException
     * @throws SlotUnavailable
     */
    private function reschedule(Request $request, Appointment $appointment, User $user): Appointment
    {
        $validated = $request->validate([
            'startsAt' => ['required', 'date'],
            'staffId' => ['required', 'integer', ...($user->hasPermissionTo(Capability::AppointmentsManageAny) ? [] : [Rule::in([$appointment->staff_id])])],
        ], [
            'staffId.in' => 'Munkatársat csak admin cserélhet.',
        ]);

        return app(RescheduleAppointment::class)->handle(
            $appointment,
            CarbonImmutable::parse($validated['startsAt']),
            Staff::findOrFail((int) $validated['staffId']),
            $user,
        );
    }
}
