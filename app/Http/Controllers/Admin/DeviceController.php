<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Operations\Device;
use App\Domains\Operations\DevicePairing;
use App\Domains\Operations\DeviceProfile;
use App\Domains\WaitingRoom\ArrivalQrCode;
use App\Domains\WaitingRoom\KioskStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Eszközök: párosítás indítása profillal, a kód egyszeri megmutatása, megszakítás,
 * visszavonás és utolsó kapcsolat.
 */
class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Device::class);

        /** @var array{deviceId: int, code: string}|null $shown A nyílt kód csak az indítás utáni első betöltésnél. */
        $shown = $request->session()->get('pairingCode');

        return Inertia::render('Admin/Devices', [
            'now' => $this->local(CarbonImmutable::now()),
            'devices' => Device::orderBy('id')->get()->map(fn (Device $device): array => [
                'id' => $device->id,
                'profile' => $device->profile,
                'name' => $device->name,
                'status' => $device->status(),
                'pairedAt' => $device->paired_at ? $this->local($device->paired_at) : null,
                'lastSeenAt' => $device->last_seen_at ? $this->local($device->last_seen_at) : null,
                'pairing' => $device->status() === 'pairing' && $device->pairing_expires_at ? [
                    'code' => $shown !== null && $shown['deviceId'] === $device->id ? $shown['code'] : null,
                    'expiresAt' => $this->local($device->pairing_expires_at),
                ] : null,
            ]),
            'kioskSettings' => KioskStatus::settings(),
            'stickerHref' => route('admin.devices.sticker'),
        ]);
    }

    public function store(Request $request, DevicePairing $pairing): RedirectResponse
    {
        Gate::authorize('create', Device::class);

        $request->validate(['profile' => ['required', Rule::enum(DeviceProfile::class)]]);

        /** @var User $admin */
        $admin = $request->user();
        $started = $pairing->start($request->enum('profile', DeviceProfile::class) ?? DeviceProfile::Kiosk, $admin);

        return to_route('admin.devices.index')
            ->with('pairingCode', ['deviceId' => $started['device']->id, 'code' => $started['code']]);
    }

    /**
     * A még párosításra váró eszköz megszakítása (a kód érvényét veszti).
     */
    public function destroy(Device $device): RedirectResponse
    {
        Gate::authorize('delete', $device);
        abort_unless($device->status() === 'pairing', 404);

        $device->delete();

        return to_route('admin.devices.index');
    }

    public function revoke(Request $request, Device $device, DevicePairing $pairing): RedirectResponse
    {
        Gate::authorize('update', $device);

        /** @var User $admin */
        $admin = $request->user();

        if ($device->revoked_at === null) {
            $pairing->revoke($device, $admin);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Visszavonva: {$device->name}."]);

        return to_route('admin.devices.index');
    }

    /**
     * Nyomtatható QR-ajtómatrica (ADR-0001). A cél a nyilvános /erkezes útvonal.
     */
    public function sticker(): Response
    {
        Gate::authorize('viewAny', Device::class);

        $targetUrl = rtrim(config('app.url'), '/').'/erkezes';

        return Inertia::render('Admin/Sticker', [
            'qrSvg' => ArrivalQrCode::svg($targetUrl),
            'targetUrl' => $targetUrl,
        ]);
    }

    private function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(config('clinic.timezone'))->toIso8601String();
    }
}
