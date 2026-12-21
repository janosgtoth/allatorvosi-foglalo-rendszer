<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\Room;
use App\Domains\Schedule\ScheduleChange;
use App\Domains\Staff\Staff;
use App\Domains\Staff\StaffInvitation;
use App\Domains\Staff\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAccountRequest;
use App\Http\Requests\Admin\UpdateAccountRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Fiókok: létrehozás meghívóval, szerepkör, inaktiválás, foglalható profil. Nyilvános regisztráció nincs.
 */
class AccountController extends Controller
{
    public function index(BookableCatalog $catalog): Response
    {
        Gate::authorize('viewAny', User::class);

        return Inertia::render('Admin/Accounts', [
            'accounts' => User::with(['roles', 'staff'])->orderBy('name')->get()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->hasRole(StaffRole::Admin) ? StaffRole::Admin : StaffRole::Staff,
                'active' => $user->active,
                'staffId' => $user->staff?->active ? $user->staff->id : null,
                'defaultRoomId' => $user->staff?->default_room_id,
                'defaultServiceId' => $user->staff?->default_service_id,
                // shortcut: a belépés idejét még nem tároljuk; ha az admin kéri, users.last_login_at a Login eseményből.
                'lastLoginAt' => null,
            ]),
            // shortcut: profilonként két lekérdezés (rendelőnként néhány orvos); sok orvosnál egy közös lekérdezés kell.
            'staff' => Staff::where('active', true)->orderBy('display_name')->get()->map(fn (Staff $staff) => [
                'id' => $staff->id,
                'displayName' => $staff->display_name,
                // Az alapértelmezett vizittípus választéka: amit a kézi foglaláskor is lát, ugyanabban a sorrendben.
                'services' => $catalog->staffServicesInCatalogOrder($staff)
                    ->map(fn (Service $service): array => ['id' => $service->id, 'name' => $service->name]),
            ]),
            // Az alapértelmezett rendelő választéka (Admin › Beosztás › Rendelők).
            'rooms' => Room::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreAccountRequest $request): RedirectResponse
    {
        $user = DB::transaction(function () use ($request): User {
            // Véletlen, senki által nem ismert jelszó: az első jelszót a meghívó linkjével állítja be.
            $user = User::create([...$request->safe()->only(['name', 'email']), 'password' => Str::password(64)]);
            $user->assignRole($request->enum('role', StaffRole::class));
            $this->syncStaffProfile($user, $request);

            return $user;
        });

        $user->notify(new StaffInvitation(Password::broker()->createToken($user)));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Fiók létrehozva: {$user->name}. A jelszóbeállító levél elment."]);

        return to_route('admin.accounts.index');
    }

    public function update(UpdateAccountRequest $request, User $user, ScheduleChange $schedule): RedirectResponse
    {
        $staff = $user->staff;

        // A munkatárs sora zárolva (ScheduleLock sorrendje), így az ellenőrzés és a mentés között nem jöhet új foglalása.
        $schedule->locked($staff ? [$staff->id] : [], function () use ($request, $user, $staff, $schedule): void {
            $field = match (true) {
                ! $request->boolean('active') => 'active',
                ! $request->boolean('bookable') => 'bookable',
                default => null,
            };

            if ($field !== null && $staff?->active) {
                $this->assertNoLiveAppointments($schedule, $staff, $field);
            }

            $user->update($request->safe()->only(['name', 'email', 'active']));
            $user->syncRoles([$request->enum('role', StaffRole::class)]);
            $this->syncStaffProfile($user, $request);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Mentve: {$user->name}"]);

        return to_route('admin.accounts.index');
    }

    /**
     * Fiók vagy profil inaktiválása csak jövőbeli függő vagy visszaigazolt vizit nélkül (spec, K2).
     */
    private function assertNoLiveAppointments(ScheduleChange $schedule, Staff $staff, string $field): void
    {
        $appointments = $schedule->liveAppointments([$staff->id]);
        $count = $appointments->count();

        if ($count > 0) {
            $first = $appointments->orderBy('starts_at')->firstOrFail()->starts_at->setTimezone(config('clinic.timezone'));

            throw ValidationException::withMessages([
                $field => "A munkatársnak {$count} jövőbeli vizitje van (első: {$first->isoFormat('MMMM D., H:mm')}). Előbb rendezze ezeket.",
            ]);
        }
    }

    /**
     * A profil nem törlődik (régi foglalások hivatkoznak rá), csak inaktív lesz.
     */
    private function syncStaffProfile(User $user, StoreAccountRequest $request): void
    {
        if ($request->boolean('bookable')) {
            $user->staff()->updateOrCreate([], [
                // A default_service_id csak módosításkor érkezik (UpdateAccountRequest): új profilnak még nincs szolgáltatása.
                ...$request->safe()->only(['display_name', 'default_room_id', 'default_service_id']),
                'active' => true,
            ]);
        } else {
            $user->staff()->update(['active' => false]);
        }
    }
}
