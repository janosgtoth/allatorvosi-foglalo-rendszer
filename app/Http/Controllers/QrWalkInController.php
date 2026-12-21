<?php

namespace App\Http\Controllers;

use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\Species;
use App\Domains\WaitingRoom\KioskStatus;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Providers\AppServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Kódkérés a gazdi telefonján időpont nélkül („Nincs időpontom”, ADR-0001): rövid panasz, opcionális faj, név és
 * e-mail nélkül. Telefononként egy aktív jegy (süti), IP-címenként (IPv6-nál /64) 5 új jegy 10 percenként (K6). Az eredmény
 * POST–átirányítás–GET mintával jön, így az újratöltés nem küld újra.
 */
class QrWalkInController extends Controller
{
    /** A telefon aktív jegye: titkosított, httpOnly süti, csak a jegy azonosítójával, a helyi nap végéig. */
    public const COOKIE = 'foglalo_qr_ticket';

    public const COMPLAINT_MAX_LENGTH = 200;

    private const MAX_TICKETS_PER_IP = 5;

    private const LIMIT_DECAY_SECONDS = 600;

    /**
     * A QR-belépő (ajtómatrica, 05/14). Ha a telefon sütije mai élő jegyre mutat, egyenesen a saját jegy oldalára visz
     * (05/13): előjegyzésnél az érkezési oldalra, különben a kódkérés oldalára.
     */
    public function entry(Request $request): Response|RedirectResponse
    {
        $ticket = self::liveTicket($request);

        if ($ticket !== null) {
            return $ticket->appointment !== null ? redirect(ArrivalLink::url($ticket->appointment)) : to_route('arrival.walk-in');
        }

        return Inertia::render('Gazdi/QrEntry', [
            'arrivalHref' => route('qr.arrival'),
            'walkInHref' => route('arrival.walk-in'),
        ]);
    }

    public function show(Request $request, KioskStatus $status): Response
    {
        $ticket = self::liveTicket($request);

        return $this->page($ticket !== null
            ? $this->issued($ticket, (bool) $request->session()->get('qr_walk_in.just_issued'))
            : $request->session()->get('qr_walk_in.state') ?? $this->issuingState($status) ?? ['kind' => 'form']);
    }

    public function store(Request $request, TicketIssuer $issuer, KioskStatus $status): RedirectResponse
    {
        $validated = $request->validate([
            'complaint' => ['required', 'string', 'max:'.self::COMPLAINT_MAX_LENGTH],
            'species' => ['nullable', Rule::enum(Species::class)],
            'submissionKey' => ['required', 'uuid'],
        ], [
            'complaint.required' => 'Írja le röviden, mi a panasz.',
            'complaint.string' => 'Írja le röviden, mi a panasz.',
            'complaint.max' => 'A panasz legfeljebb '.self::COMPLAINT_MAX_LENGTH.' karakter lehet.',
            'species.*' => 'Válasszon a felsorolt fajok közül.',
            'submissionKey.*' => 'A kódkérés nem azonosítható. Kérjük, töltse újra az oldalt.',
        ]);

        $limiterKey = 'qr-walk-in:'.AppServiceProvider::clientKey((string) $request->ip());
        // Az ismételt beküldés (dupla koppintás, elveszett válasz) a már kiadott mai jegyet kapja, korlát nélkül.
        $isRepeat = $issuer->walkInFor($validated['submissionKey']) !== null;

        // Szünet, zárva vagy már van élő jegye: a GET mutatja az állapotot, új jegy nélkül.
        if (! $isRepeat && ($this->issuingState($status) !== null || self::liveTicket($request) !== null)) {
            return to_route('arrival.walk-in');
        }

        if (! $isRepeat && RateLimiter::tooManyAttempts($limiterKey, self::MAX_TICKETS_PER_IP)) {
            Log::info('qr_walk_in.rate_limited', [
                'ip_fingerprint' => substr(hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')), 0, 16),
            ]);

            return to_route('arrival.walk-in')->with('qr_walk_in.state', [
                'kind' => 'rate_limited',
                'retryAt' => now(config('clinic.timezone'))->addSeconds(RateLimiter::availableIn($limiterKey))->toIso8601String(),
            ]);
        }

        $ticket = $issuer->issueWalkIn(TicketSource::Qr, $validated['submissionKey'], $validated['complaint'], $request->enum('species', Species::class));

        if ($ticket->wasRecentlyCreated) {
            RateLimiter::hit($limiterKey, self::LIMIT_DECAY_SECONDS);
            Log::info('qr_walk_in.issued', ['ticket_id' => $ticket->id]);
        }

        return to_route('arrival.walk-in')
            ->with('qr_walk_in.just_issued', $ticket->wasRecentlyCreated)
            ->withCookie(self::ticketCookie($request, $ticket));
    }

    /** A telefon jegysütije; a kódkérés, a „Megérkeztem” és a QR-érkezés is ezt állítja be (a becslés ebből olvas, 05/13). */
    public static function ticketCookie(Request $request, Ticket $ticket): Cookie
    {
        $now = CarbonImmutable::now(config('clinic.timezone'));

        return cookie(
            self::COOKIE,
            (string) $ticket->id,
            minutes: (int) ceil($now->diffInSeconds($now->endOfDay()) / 60),
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        );
    }

    /** A süti mai, élő (waiting, called, serving) jegye; különben null. */
    public static function liveTicket(Request $request): ?Ticket
    {
        return Ticket::query()
            ->whereKey((int) $request->cookie(self::COOKIE))
            ->where('service_date', now(config('clinic.timezone'))->toDateString())
            ->whereIn('status', [TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving])
            ->first();
    }

    /**
     * A kódkiadás állapota a telefon alakjában (KioskStatus), vagy null, ha kérhető kód.
     *
     * @return array{kind: 'paused', message: string}|array{kind: 'closed', opensAt: string|null}|null
     */
    private function issuingState(KioskStatus $status): ?array
    {
        $state = $status->current(CarbonImmutable::now(config('clinic.timezone')));

        return match ($state['kind']) {
            'ready' => null,
            'paused' => ['kind' => 'paused', 'message' => $state['message']],
            'closed' => ['kind' => 'closed', 'opensAt' => $state['nextOpeningAt']],
        };
    }

    /**
     * @return array{kind: 'issued', code: string, issuedAt: string|null, justIssued: bool}
     */
    private function issued(Ticket $ticket, bool $justIssued): array
    {
        return [
            'kind' => 'issued',
            'code' => $ticket->code,
            'issuedAt' => $ticket->arrived_at?->setTimezone(config('clinic.timezone'))->toIso8601String(),
            'justIssued' => $justIssued,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function page(array $state): Response
    {
        return Inertia::render('Gazdi/QrWalkIn', [
            'state' => $state,
            'formUrl' => route('arrival.walk-in.store'),
            'entryHref' => url('/erkezes'),
            'complaintMaxLength' => self::COMPLAINT_MAX_LENGTH,
            'submissionKey' => (string) Str::uuid(),
            'statusUrl' => route('arrival.status'),
        ]);
    }
}
