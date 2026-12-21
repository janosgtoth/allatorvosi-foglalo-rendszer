<?php

namespace App\Http\Controllers\Staff;

use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketActions;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Jegyműveletek a zárt listából (POST /jegyek/{ticket}/{muvelet}). Siker után vissza a napi nézetre;
 * ütközésnél vissza a `ticket` hibával.
 */
class TicketController extends Controller
{
    public function perform(Request $request, Ticket $ticket, string $action, TicketActions $actions): RedirectResponse
    {
        Gate::authorize('update', $ticket);

        /** @var User $user */
        $user = $request->user();

        match ($action) {
            'behivas' => $actions->call($ticket, $user, $request->validate(
                ['destination' => ['nullable', 'string', 'max:40']],
                ['destination.max' => 'A célállomás legfeljebb 40 karakter lehet.'],
            )['destination'] ?? null),
            'ismetles' => $actions->repeat($ticket, $user),
            'vissza-a-sorba' => $actions->requeue($ticket, $user),
            'ellatas-kezdete' => $actions->start($ticket, $user),
            'ellatas-vege' => $actions->finish($ticket, $user),
            'ervenytelenites' => $actions->void($ticket, $user, $request->validate(
                ['reason' => ['required', 'string', 'max:200']],
                [
                    'reason.required' => 'Adja meg az érvénytelenítés indokát.',
                    'reason.max' => 'Az indoklás legfeljebb 200 karakter lehet.',
                ],
            )['reason']),
            default => abort(404), // az útvonal már szűri a zárt listát
        };

        return back(fallback: route('staff.day'));
    }
}
