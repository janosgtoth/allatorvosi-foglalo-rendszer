<?php

namespace App\Http\Controllers\Booking;

use App\Domains\Availability\Slot;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A gazdi időpontválasztása és a legkorábbi találat (ATVETEL 04, 08-as jegy). A válasz csak szabad kezdéseket tartalmaz,
 * más foglalás adatát nem; a nem nyilvánosan foglalható szolgáltatásra vagy nem alkalmas munkatársra 404.
 */
class BookingSlotController extends Controller
{
    public function __construct(private BookableCatalog $catalog, private SlotFinder $finder) {}

    /**
     * booking.slots: GET /foglalas/idopont (?szolgaltatas=&munkatars=<id>|barki&nap=)
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $service = $this->service($request);
        $staffParam = $request->query('munkatars');
        $staff = $staffParam === 'barki' ? null : $service->staff->find(filter_var($staffParam, FILTER_VALIDATE_INT) ?: 0);
        abort_if($staffParam !== 'barki' && $staff === null, 404);
        abort_if(validator($request->query(), ['nap' => ['nullable', 'string', 'date_format:Y-m-d']])->fails(), 404);

        $horizon = $this->finder->publicHorizon();
        $dayHref = fn (CarbonImmutable $day): string => route('booking.slots', [
            'szolgaltatas' => $service->id,
            'munkatars' => $staffParam,
            'nap' => $day->toDateString(),
        ]);
        $date = CarbonImmutable::parse($request->query('nap') ?? $horizon['first']->toDateString(), config('clinic.timezone'));

        if ($date->lt($horizon['first']) || $date->gt($horizon['last'])) {
            return redirect($dayHref($date->lt($horizon['first']) ? $horizon['first'] : $horizon['last']));
        }

        $slots = $this->finder->publicStarts($service, $staff, $date);
        $next = $slots === [] ? $this->finder->nextPublicDate($service, $staff, $date) : null;
        // A 09 ütközési flash-e: a 03 SlotUnavailable magyar üzenete.
        $conflict = $request->session()->get('conflict');

        return Inertia::render('Gazdi/ChooseSlot', [
            'picks' => [
                $this->visitLine($service),
                ['label' => 'Munkatárs', 'value' => $staff->display_name ?? 'Bárki'],
            ],
            'date' => $date->toDateString(),
            'slots' => $this->linked($service, $slots, anyone: $staff === null),
            'staff' => $this->staffMembers($staff === null ? $service->staff->all() : [$staff]),
            'nextAvailable' => $next === null ? null : ['date' => $next->toDateString(), 'href' => $dayHref($next)],
            'prevDayHref' => $date->gt($horizon['first']) ? $dayHref($date->subDay()) : null,
            'nextDayHref' => $date->lt($horizon['last']) ? $dayHref($date->addDay()) : null,
            'conflict' => $conflict,
            'retainedDetails' => $conflict !== null ? $request->session()->get('booking.draft.details') : null,
            'backHref' => route('booking.by-service.staff', ['szolgaltatas' => $service->id]),
        ]);
    }

    /**
     * booking.earliest.result: GET /foglalas/legkorabbi/talalat (?szolgaltatas=)
     */
    public function earliest(Request $request): Response
    {
        $service = $this->service($request);
        $options = $this->finder->earliestPublic($service);

        return Inertia::render('Gazdi/Earliest', [
            'picks' => [$this->visitLine($service)],
            'options' => $this->linked($service, $options, anyone: true),
            'staff' => $this->staffMembers($service->staff->all()),
            'allSlotsHref' => route('booking.slots', array_filter([
                'szolgaltatas' => $service->id,
                'munkatars' => 'barki',
                'nap' => isset($options[0]) ? $options[0]->startsAt->setTimezone(config('clinic.timezone'))->toDateString() : null,
            ])),
            'backHref' => route('booking.earliest'),
        ]);
    }

    /**
     * A nyilvánosan foglalható szolgáltatás az alkalmas munkatársaival (staff); egyébként 404.
     */
    private function service(Request $request): Service
    {
        $id = filter_var($request->query('szolgaltatas'), FILTER_VALIDATE_INT);
        $service = $id === false ? null : $this->catalog->bookableServices(Channel::Public)->find($id);
        abort_if($service === null, 404);

        return $service;
    }

    /**
     * @param  list<Slot>  $slots
     * @param  bool  $anyone  „Bárki” lista vagy legkorábbi találat: a `mod=barki` miatt ütközéskor a 09 a „Bárki” listára visz vissza.
     * @return list<array<string, mixed>> SlotOption + href a booking.details-re
     */
    private function linked(Service $service, array $slots, bool $anyone): array
    {
        return array_map(fn (Slot $slot): array => [...$slot->toArray(), 'href' => route('booking.details', [
            'szolgaltatas' => $service->id,
            'munkatars' => $slot->staffId,
            'kezdes' => $slot->toArray()['startsAt'],
            ...($anyone ? ['mod' => 'barki'] : []),
        ])], $slots);
    }

    /**
     * @param  array<int, Staff>  $staff
     * @return list<array{id: int, displayName: string}>
     */
    private function staffMembers(array $staff): array
    {
        return array_values(array_map(fn (Staff $member): array => ['id' => $member->id, 'displayName' => $member->display_name], $staff));
    }

    /**
     * @return array{label: string, value: string}
     */
    private function visitLine(Service $service): array
    {
        return BookingCatalogController::visitLine(['name' => $service->name, 'durationMin' => $service->duration_min]);
    }
}
