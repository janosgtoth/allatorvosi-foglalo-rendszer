<?php

namespace App\Http\Middleware;

use App\Domains\Appointments\PendingRequestAlerts;
use App\Domains\Staff\Capability;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // A rendelő nyilvános adatai (config/clinic.php); a gazdi oldalak és a matrica ezt olvassa.
            'clinic' => [
                'name' => config('clinic.name'),
                'shortName' => config('clinic.short_name'),
                'address' => config('clinic.address'),
                'phone' => config('clinic.phone'),
            ],
            'auth' => [
                'user' => $request->user(),
                // Csak a sáv Admin linkjéhez; az admin útvonalakat a szerver ettől függetlenül ellenőrzi.
                'canViewAdmin' => $request->user()?->can(Capability::OverviewView->value) ?? false,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'pendingAlert' => fn (): ?array => $this->pendingAlert($request),
        ];
    }

    /**
     * K7: a két nyitvatartási óránál régebben függő kérelmek száma, csak overview.view joggal (máskor a lekérdezés sem fut).
     * Név, kisállatnév és panasz nincs benne.
     *
     * @return array{count: int, oldestCreatedAt: string}|null
     */
    private function pendingAlert(Request $request): ?array
    {
        if (! $request->user()?->can(Capability::OverviewView->value)) {
            return null;
        }

        $overdue = app(PendingRequestAlerts::class)->overdue(CarbonImmutable::now());

        return $overdue->isEmpty() ? null : [
            'count' => $overdue->count(),
            'oldestCreatedAt' => $overdue->first()->created_at->setTimezone(config('clinic.timezone'))->toIso8601String(),
        ];
    }
}
