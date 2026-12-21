<?php

namespace App\Http\Controllers;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\WaitingRoom\ArrivalChannel;
use App\Domains\WaitingRoom\ArrivalWindow;
use App\Domains\WaitingRoom\RecordArrival;
use App\Domains\WaitingRoom\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Az e-mailes „Megérkeztem” oldal (Gazdi/Arrival). A GET semmit nem ír; érvénytelen linknél semmilyen foglalási adat nem megy ki.
 * Az {appointment} szöveg: ismeretlen azonosítóra is az „érvénytelen” oldal jár, nem 404.
 */
class ArrivalController extends Controller
{
    public function show(Request $request, string $appointment): Response
    {
        return $this->page($request, $appointment, justArrived: (bool) $request->session()->get('justArrived'));
    }

    public function store(Request $request, string $appointment, RecordArrival $recordArrival): Response|RedirectResponse
    {
        $model = $this->find($request, $appointment);

        if ($model !== null) {
            try {
                $result = $recordArrival->handle($model, ArrivalChannel::EmailLink);

                return redirect(ArrivalLink::url($model))
                    ->with('justArrived', $result['justArrived'])
                    ->withCookie(QrWalkInController::ticketCookie($request, $result['ticket']));
            } catch (ValidationException) {
                // A hibát az állapotoldal mutatja (korai, lezárult vagy érvénytelen).
            }
        }

        return $this->page($request, $appointment);
    }

    /** Az aláírásnak megfelelő vizit, vagy null (ismeretlen azonosító, hibás aláírás, régi credential_version). */
    private function find(Request $request, string $publicId): ?Appointment
    {
        $appointment = Appointment::with(['staff', 'details'])->firstWhere('public_id', $publicId);

        return $appointment !== null && ArrivalLink::isValid($appointment, $request->query('v'), $request->query('s'))
            ? $appointment
            : null;
    }

    private function page(Request $request, string $publicId, bool $justArrived = false): Response
    {
        $appointment = $this->find($request, $publicId);
        $state = $appointment !== null ? $this->state($appointment) : ['kind' => 'invalid'];

        return Inertia::render('Gazdi/Arrival', [
            'state' => $state,
            'staff' => isset($state['appointment']) ? ['displayName' => $appointment->staff->display_name] : null,
            'submitUrl' => $appointment !== null ? ArrivalLink::url($appointment) : $request->url(),
            'justArrived' => $justArrived,
            'statusUrl' => route('arrival.status'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Appointment $appointment): array
    {
        $ticket = RecordArrival::liveTicket($appointment);

        if ($ticket !== null && in_array($ticket->status, RecordArrival::ARRIVED, true)) {
            return ['kind' => 'arrived', 'appointment' => $this->appointment($appointment), 'arrivedAt' => $this->local($ticket->arrived_at)];
        }

        if ($appointment->status !== AppointmentStatus::Confirmed || $ticket?->status !== TicketStatus::Reserved) {
            return ['kind' => 'invalid'];
        }

        $now = now();

        return match (true) {
            $now->lessThan(ArrivalWindow::opensAt($appointment)) => [
                'kind' => 'too_early',
                'appointment' => $this->appointment($appointment),
                'opensAt' => $this->local(ArrivalWindow::opensAt($appointment)),
            ],
            ArrivalWindow::isOpen($appointment, $now) => ['kind' => 'ready', 'appointment' => $this->appointment($appointment)],
            default => ['kind' => 'expired'],
        };
    }

    /**
     * A TS ArrivalAppointment: csak ami a gazdi oldalán kell (K10). Belső azonosító, munkatárs, állapot,
     * a gazdi neve, e-mail-címe és a panasz nem megy ki.
     *
     * @return array<string, mixed>
     */
    private function appointment(Appointment $appointment): array
    {
        $ticket = RecordArrival::liveTicket($appointment);

        return [
            'serviceName' => $appointment->service_name,
            'durationMin' => $appointment->duration_min,
            'startsAt' => $this->local($appointment->starts_at),
            'endsAt' => $this->local($appointment->ends_at),
            'details' => $appointment->details ? ['petName' => $appointment->details->pet_name] : null,
            'ticket' => $ticket ? [
                'code' => $ticket->code,
                'status' => $ticket->status,
                'arrivedAt' => $ticket->arrived_at ? $this->local($ticket->arrived_at) : null,
            ] : null,
        ];
    }

    private function local(?CarbonImmutable $moment): ?string
    {
        return $moment?->setTimezone(config('clinic.timezone'))->toIso8601String();
    }
}
