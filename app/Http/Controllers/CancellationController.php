<?php

namespace App\Http\Controllers;

use App\Domains\Appointments\Actions\CancelAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\WaitingRoom\RecordArrival;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Az e-mailes lemondás és kérelem-visszavonás (Gazdi/Cancel, demó-visszajelzés 05). A GET semmit nem ír; az ArrivalLink
 * aláírását használja külön céllal. A lemondás után a link a „lemondva” állapotot mutatja (credential_version − 1),
 * így az ismételt küldés ugyanazt adja. Érvénytelen linknél semmilyen foglalási adat nem megy ki.
 */
class CancellationController extends Controller
{
    public function show(Request $request, string $appointment): Response
    {
        return $this->page($request, $appointment);
    }

    public function store(Request $request, string $appointment, CancelAppointment $cancelAppointment): Response|RedirectResponse
    {
        $model = Appointment::firstWhere('public_id', $appointment);

        if ($model !== null && $this->signedVersion($request, $model) === $model->credential_version) {
            try {
                $cancelAppointment->handle($model, null);

                return redirect()->to($request->getRequestUri())->with('justCancelled', true);
            } catch (ValidationException) {
                // Az okot az állapotoldal mutatja (elkezdődött, megérkezett, közben lemondták vagy átfoglalták).
            }
        }

        return $this->page($request, $appointment);
    }

    private function signedVersion(Request $request, Appointment $appointment): ?int
    {
        return ArrivalLink::signedVersion($appointment, $request->query('v'), $request->query('s'), 'cancel');
    }

    private function page(Request $request, string $publicId): Response
    {
        $appointment = Appointment::with(['staff', 'details'])->firstWhere('public_id', $publicId);
        $state = $appointment !== null ? $this->state($appointment, $this->signedVersion($request, $appointment)) : ['kind' => 'invalid'];

        return Inertia::render('Gazdi/Cancel', [
            'state' => $state,
            'staff' => isset($state['appointment']) ? ['displayName' => $appointment->staff->display_name] : null,
            'submitUrl' => $request->getRequestUri(),
            'justCancelled' => (bool) $request->session()->get('justCancelled'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Appointment $appointment, ?int $version): array
    {
        if ($version === null) {
            return ['kind' => 'invalid'];
        }

        // A lemondás egyet léptet a credential_versionön: a link gazdája a „lemondva” oldalt látja, nem hibát.
        if ($appointment->status === AppointmentStatus::Cancelled && $version === $appointment->credential_version - 1) {
            return ['kind' => 'cancelled', 'appointment' => $this->appointment($appointment)];
        }

        if ($version !== $appointment->credential_version) {
            return ['kind' => 'invalid'];
        }

        $ticket = RecordArrival::liveTicket($appointment);

        return match (true) {
            $ticket !== null && in_array($ticket->status, RecordArrival::ARRIVED, true) => ['kind' => 'arrived'],
            $appointment->status === AppointmentStatus::Expired => ['kind' => 'expired'],
            ! in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true) => ['kind' => 'invalid'],
            ! now()->lessThan($appointment->starts_at) => ['kind' => 'started', 'appointment' => $this->appointment($appointment)],
            default => [
                'kind' => 'ready',
                'pending' => $appointment->status === AppointmentStatus::Pending,
                'appointment' => $this->appointment($appointment),
            ],
        };
    }

    /**
     * Csak ami a gazdi oldalán kell: gazdinév, e-mail, panasz és belső azonosító nem megy ki.
     *
     * @return array<string, mixed>
     */
    private function appointment(Appointment $appointment): array
    {
        return [
            'serviceName' => $appointment->service_name,
            'durationMin' => $appointment->duration_min,
            'startsAt' => $this->local($appointment->starts_at),
            'endsAt' => $this->local($appointment->ends_at),
            'details' => $appointment->details ? ['petName' => $appointment->details->pet_name] : null,
        ];
    }

    private function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(config('clinic.timezone'))->toIso8601String();
    }
}
