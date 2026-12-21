<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Appointments\BookingDetails;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Notifications\OutboxStatus;
use App\Domains\Notifications\SendOutboxMail;
use App\Domains\Staff\Capability;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Levélhibák: a végleg sikertelen foglalási levelek, kézi újraküldés és címjavítás.
 * A propsokban csak a címzett e-mail-címe szerepel; név, kisállatnév és panasz nem.
 */
class MailFailureController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(Capability::MailFailuresManage->value);

        return Inertia::render('Admin/MailFailures', [
            'now' => CarbonImmutable::now()->toIso8601String(),
            'failures' => $this->resendable(OutboxMail::with('appointment.details'))
                ->latest('last_attempt_at')->latest('id')
                ->get()
                ->map(fn (OutboxMail $mail): array => [
                    'id' => $mail->id,
                    'appointmentId' => $mail->appointment_id,
                    'recipient' => $mail->appointment->details?->email,
                    'kind' => $mail->kind,
                    'attempts' => $mail->attempts,
                    // A job nélkül maradt függő sornak nincs próbálkozása: a sorba állítás ideje látszik.
                    'lastError' => $mail->last_error ?? 'A küldés nem indult el.',
                    'lastAttemptAt' => ($mail->last_attempt_at ?? $mail->created_at)?->toIso8601String(),
                ]),
            'health' => [
                'oldestPendingAt' => OutboxMail::where('status', OutboxStatus::Pending)->oldest()->first()?->created_at?->toIso8601String(),
                // shortcut: a mentés ideje az ATVETEL 06-ban jön; addig null.
                'lastBackupAt' => null,
            ],
        ]);
    }

    public function retry(OutboxMail $outboxMail): RedirectResponse
    {
        Gate::authorize(Capability::MailFailuresManage->value);

        $this->requeue($outboxMail);

        return $this->queued();
    }

    /** Címjavítás: a booking_details.email írása, majd újraküldés. Anonimizált vizitnél nincs írás. */
    public function update(Request $request, OutboxMail $outboxMail): RedirectResponse
    {
        Gate::authorize(Capability::MailFailuresManage->value);

        $recipient = $request->validate(
            ['recipient' => ['required', 'string', 'email', 'max:255']],
            [],
            ['recipient' => 'az e-mail-cím'],
        )['recipient'];

        DB::transaction(function () use ($outboxMail, $recipient): void {
            $written = BookingDetails::where('appointment_id', $outboxMail->appointment_id)
                ->whereNull('anonymized_at')
                ->update(['email' => $recipient]);

            if ($written === 0) {
                throw ValidationException::withMessages(['recipient' => 'Ennek a vizitnek a személyes adatai már törölve vannak.']);
            }

            $this->requeue($outboxMail);
        });

        return $this->queued();
    }

    /**
     * Újraküldhető: a végleg sikertelen sor, és a 15 percnél régebbi, egyszer sem próbált függő sor (a COMMIT és a job
     * beszúrása között leállt folyamat után job nélkül maradhat).
     *
     * @param  Builder<OutboxMail>  $query
     * @return Builder<OutboxMail>
     */
    private function resendable(Builder $query): Builder
    {
        return $query->where(fn (Builder $resendable) => $resendable
            ->where('status', OutboxStatus::Failed)
            ->orWhere(fn (Builder $stuck) => $stuck
                ->where('status', OutboxStatus::Pending)
                ->where('attempts', 0)
                ->where('created_at', '<', now()->subMinutes(15))));
    }

    /**
     * Feltételes írás: más sor nem állítható vissza. A függő sor kettős kattintásra két jobot kaphat, de a job
     * sorzárral és állapotellenőrzéssel küld, így levél csak egyszer megy. Ha közben elavult vagy nincs címe, skipped lesz.
     */
    private function requeue(OutboxMail $outboxMail): void
    {
        $requeued = $this->resendable(OutboxMail::whereKey($outboxMail->id))
            ->update(['status' => OutboxStatus::Pending, 'last_error' => null]);

        if ($requeued === 0) {
            throw ValidationException::withMessages(['retry' => 'Ez a levél már nincs a sikertelen küldések között.']);
        }

        SendOutboxMail::dispatch($outboxMail->id)->afterCommit();
    }

    private function queued(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Újraküldés sorba állítva.']);

        return to_route('admin.mail-failures.index');
    }
}
