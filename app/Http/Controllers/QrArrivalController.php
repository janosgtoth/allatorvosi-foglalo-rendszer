<?php

namespace App\Http\Controllers;

use App\Domains\Appointments\AppointmentStatus;
use App\Domains\WaitingRoom\ArrivalChannel;
use App\Domains\WaitingRoom\ArrivalWindow;
use App\Domains\WaitingRoom\PetNameMatcher;
use App\Domains\WaitingRoom\RecordArrival;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Providers\AppServiceProvider;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * QR-érkezés előjegyzéssel („Van időpontom”, ADR-0001): behívókód + kisállatnév. Hibás párosnál nem derül ki,
 * melyik adat volt rossz, és foglalási adat nem megy ki. IP-címenként (IPv6-nál /64) 10 sikertelen páros 10 percen belül (K4).
 */
class QrArrivalController extends Controller
{
    private const MAX_FAILURES = 10;

    private const FAILURE_DECAY_SECONDS = 600;

    public function show(Request $request): Response
    {
        $ticket = $this->rememberedTicket($request);

        return $this->page($ticket !== null
            ? $this->arrived($ticket, (bool) $request->session()->get('qr_arrival.just_arrived'))
            : ['kind' => 'form', 'mismatch' => false]);
    }

    public function store(Request $request, RecordArrival $recordArrival): Response|RedirectResponse
    {
        $limiterKey = 'qr-arrival:'.AppServiceProvider::clientKey((string) $request->ip());

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_FAILURES)) {
            return $this->page(['kind' => 'rate_limited', 'retryAt' => $this->local(now()->addSeconds(RateLimiter::availableIn($limiterKey)))]);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'size:4'],
            'petName' => ['required', 'string', 'max:60'],
        ], [
            'code.*' => 'Adja meg a négykarakteres behívókódot.',
            'petName.required' => 'Adja meg a kisállat nevét.',
            'petName.string' => 'Adja meg a kisállat nevét.',
            'petName.max' => 'A kisállat neve legfeljebb 60 karakter lehet.',
        ]);

        $ticket = PetNameMatcher::pick($this->candidate(Str::upper($validated['code'])), $validated['petName']);

        if ($ticket === null) {
            RateLimiter::hit($limiterKey, self::FAILURE_DECAY_SECONDS);
            Log::info('qr_arrival.mismatch', [
                'ip_fingerprint' => substr(hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')), 0, 16),
                'failures' => RateLimiter::attempts($limiterKey),
            ]);

            return $this->page(['kind' => 'form', 'mismatch' => true]);
        }

        $appointment = $ticket->appointment;

        try {
            $result = $recordArrival->handle($appointment, ArrivalChannel::Qr);
        } catch (ValidationException) {
            return $this->page(now()->lessThan(ArrivalWindow::opensAt($appointment))
                ? ['kind' => 'too_early', 'opensAt' => $this->local(ArrivalWindow::opensAt($appointment))]
                : ['kind' => 'unavailable']);
        }

        Log::info('qr_arrival.recorded', ['ticket_id' => $result['ticket']->id]);
        $request->session()->put('qr_arrival.ticket_id', $result['ticket']->id);

        return to_route('qr.arrival')
            ->with('qr_arrival.just_arrived', $result['justArrived'])
            ->withCookie(QrWalkInController::ticketCookie($request, $result['ticket']));
    }

    /** A mai nap előjegyzett jegye a kóddal, visszaigazolt vizittel. A (service_date, code) egyedi, ez legfeljebb egy jegy. */
    private function candidate(string $code): ?Ticket
    {
        return Ticket::with('appointment.details')
            ->where('service_date', now(config('clinic.timezone'))->toDateString())
            ->where('code', $code)
            ->where('source', TicketSource::Appointment)
            ->whereIn('status', [TicketStatus::Reserved, ...RecordArrival::ARRIVED])
            ->whereHas('appointment', fn ($query) => $query->where('status', AppointmentStatus::Confirmed))
            ->first();
    }

    /** A munkamenetben megjegyzett, ma már megérkezett jegy: az újratöltés így az érkezést mutatja, nem üres űrlapot. */
    private function rememberedTicket(Request $request): ?Ticket
    {
        $ticket = Ticket::find((int) $request->session()->get('qr_arrival.ticket_id'));

        return $ticket !== null
            && in_array($ticket->status, RecordArrival::ARRIVED, true)
            && $ticket->service_date->toDateString() === now(config('clinic.timezone'))->toDateString()
                ? $ticket
                : null;
    }

    /**
     * @return array{kind: 'arrived', code: string, arrivedAt: string|null, justArrived: bool}
     */
    private function arrived(Ticket $ticket, bool $justArrived): array
    {
        return ['kind' => 'arrived', 'code' => $ticket->code, 'arrivedAt' => $this->local($ticket->arrived_at), 'justArrived' => $justArrived];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function page(array $state): Response
    {
        return Inertia::render('Gazdi/QrArrival', [
            'state' => $state,
            'formUrl' => route('qr.arrival.store'),
            'entryHref' => url('/erkezes'),
            'statusUrl' => route('arrival.status'),
        ]);
    }

    private function local(?CarbonInterface $moment): ?string
    {
        return $moment?->setTimezone(config('clinic.timezone'))->toIso8601String();
    }
}
