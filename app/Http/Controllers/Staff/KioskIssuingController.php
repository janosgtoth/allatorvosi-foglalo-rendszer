<?php

namespace App\Http\Controllers\Staff;

use App\Domains\Schedule\ClinicSettings;
use App\Domains\WaitingRoom\WaitingRoomSignal;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * PUT /varoterem/kodkiadas: a sorszámkiadó kézi szüneteltetése és tájékoztató szövege. A várólista
 * kapcsolója és az Admin › Eszközök oldal is ide ment; a tablet a következő lekérdezésnél látja.
 */
class KioskIssuingController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('updateKioskIssuing', ClinicSettings::class);

        // Csak a küldött mező íródik: a szövegmentés nem írhatja vissza egy régi oldal szünetállapotát.
        if (! $request->hasAny(['paused', 'message'])) {
            throw ValidationException::withMessages(['paused' => 'Adja meg a kódkiadás állapotát vagy a tájékoztató szöveget.']);
        }

        $validated = $request->validate([
            'paused' => ['sometimes', 'required', 'boolean'],
            'message' => ['sometimes', 'nullable', 'string', 'max:200'],
        ], [
            'paused.required' => 'Adja meg, hogy szüneteljen-e a kódkiadás.',
            'paused.boolean' => 'A kódkiadás állapota érvénytelen.',
            'message.max' => 'A tájékoztató szöveg legfeljebb 200 karakter lehet.',
        ]);

        $settings = ClinicSettings::current();

        if (array_key_exists('paused', $validated)) {
            $settings->kiosk_issuing_paused = (bool) $validated['paused'];
        }

        if (array_key_exists('message', $validated)) {
            $settings->kiosk_paused_message = $validated['message'];
        }

        $settings->save();

        // A többi munkatárs várólistáján is átvált a kapcsoló (a napi nézet jelzésre újraolvas).
        WaitingRoomSignal::dispatch();

        if (! array_key_exists('paused', $validated)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Mentve. A tájékoztató szöveg frissült.']);

            return back(fallback: route('staff.day'));
        }

        $paused = $settings->kiosk_issuing_paused;
        Log::info($paused ? 'waiting_room.issuing_paused' : 'waiting_room.issuing_resumed', ['user_id' => $request->user()?->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $paused ? 'Mentve. A sorszámkiadó most nem ad ki kódot.' : 'Mentve. A sorszámkiadó kódot ad ki.']);

        return back(fallback: route('staff.day'));
    }
}
