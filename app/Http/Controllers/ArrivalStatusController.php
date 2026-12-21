<?php

namespace App\Http\Controllers;

use App\Domains\WaitingRoom\WaitEstimate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A gazdi telefonjának lekérdezése (05/13): a süti saját, mai, élő jegyének állapota, várakozónál a becsléssel.
 * Más jegy kódja, neve vagy orvosa nem megy ki; a saját orvos sem. Süti vagy élő jegy nélkül 404.
 */
class ArrivalStatusController extends Controller
{
    public function __invoke(Request $request, WaitEstimate $waitEstimate): JsonResponse
    {
        $ticket = QrWalkInController::liveTicket($request) ?? abort(404);
        $estimate = $waitEstimate->for($ticket, CarbonImmutable::now());

        // A refresh nem fölösleges: ha közben behívták, a régi „waiting” becslés nélkül menne ki.
        return response()->json($estimate !== null
            ? ['status' => 'waiting', ...$estimate]
            : ['status' => $ticket->refresh()->status]);
    }
}
