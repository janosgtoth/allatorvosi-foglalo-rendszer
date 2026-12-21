<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceMenu;
use App\Domains\Schedule\ScheduleChange;
use App\Domains\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Http\Requests\Admin\ServiceRequest;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Szolgáltatások: kategóriák, almenük és szolgáltatások kezelése (KOVETELMENYEK 3.). Törlés nincs, csak archiválás.
 * A régi vizitek neve és hossza pillanatkép, ezért a módosítás nem nyúl hozzájuk.
 */
class ServiceCatalogController extends Controller
{
    public function __construct(private ServiceMenu $menu, private ScheduleChange $schedule) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Service::class);

        $categories = Category::all()->groupBy(fn (Category $category): int => $category->parent_id ?? 0);
        $services = Service::with('staff')->get()->groupBy('category_id');

        return Inertia::render('Admin/Services', [
            'tree' => $this->branch(0, $categories, $services),
            'staff' => Staff::where('active', true)->orderBy('display_name')->get()->map(fn (Staff $staff): array => [
                'id' => $staff->id,
                'displayName' => $staff->display_name,
            ]),
            // A munkatárs kivételét megakasztó vizitek, csak az elutasított mentés utáni betöltésnél.
            'conflicts' => $request->session()->get('serviceConflicts', []),
        ]);
    }

    public function storeCategory(CategoryRequest $request): RedirectResponse
    {
        $parentId = $request->filled('parent_id') ? $request->integer('parent_id') : null;
        $category = Category::create([
            'name' => $request->validated('name'),
            'parent_id' => $parentId,
            'sort_order' => $this->menu->nextSortOrder($parentId),
        ]);

        $this->log('category.created', $request, ['category_id' => $category->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Mentve: {$category->name}"]);

        return to_route('admin.services.index');
    }

    public function updateCategory(CategoryRequest $request, Category $category): RedirectResponse
    {
        $category->fill($request->safe()->only(['name', 'parent_id', 'active']));

        if ($category->isDirty('parent_id')) {
            $category->sort_order = $this->menu->nextSortOrder($category->parent_id === null ? null : (int) $category->parent_id);
        }

        $activeChanged = $category->isDirty('active');
        $category->save();

        $this->log($activeChanged ? ($category->active ? 'category.restored' : 'category.archived') : 'category.updated', $request, ['category_id' => $category->id]);
        $this->flashSaved(
            $category->name,
            $activeChanged ? $category->active : null,
            fn (): int => $this->menu->liveAppointments(
                Service::whereIn('category_id', $this->menu->categoryWithDescendants($category))->pluck('id')->map(intval(...))->all(),
            )->count(),
        );

        return to_route('admin.services.index');
    }

    public function storeService(ServiceRequest $request): RedirectResponse
    {
        $service = DB::transaction(function () use ($request): Service {
            $service = Service::create([
                ...$request->safe()->only(['name', 'category_id', 'duration_min', 'visibility', 'approval_mode']),
                'sort_order' => $this->menu->nextSortOrder($request->integer('category_id')),
            ]);
            $service->staff()->sync($request->validated('staff_ids', []));

            return $service;
        });

        $this->log('service.created', $request, ['service_id' => $service->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Mentve: {$service->name}"]);

        return to_route('admin.services.index');
    }

    public function updateService(ServiceRequest $request, Service $service): RedirectResponse
    {
        $staffIds = $request->has('staff_ids') ? array_map(intval(...), $request->validated('staff_ids')) : null;

        /** @var array<int, mixed> $conflicts */
        $conflicts = [];
        $archived = $service->archived_at !== null;

        $removed = $staffIds === null ? [] : array_values(array_diff($service->staff()->pluck('staff.id')->all(), $staffIds));

        // A kivett munkatársak sora zárolva (ScheduleLock sorrendje), így közben nem jöhet új foglalásuk ebből.
        $this->schedule->locked($removed, function () use ($request, $service, $staffIds, $removed, &$conflicts): void {
            if ($staffIds !== null) {
                $conflicts = $this->menu->staffRemovalConflicts($service, $removed);

                if ($conflicts !== []) {
                    return;
                }
            }

            $service->fill($request->safe()->only(['name', 'category_id', 'duration_min', 'visibility', 'approval_mode']));

            if ($request->has('active')) {
                $service->archived_at = $request->boolean('active') ? null : ($service->archived_at ?? Carbon::now());
            }

            if ($service->isDirty('category_id')) {
                $service->sort_order = $this->menu->nextSortOrder((int) $service->category_id);
            }

            $service->save();

            if ($staffIds !== null) {
                $service->staff()->sync($staffIds);
            }
        }, errorKey: 'staff_ids');

        if ($conflicts !== []) {
            $this->log('service.staff_removal_blocked', $request, ['service_id' => $service->id, 'appointment_ids' => array_column($conflicts, 'appointmentId')]);

            return to_route('admin.services.index')
                ->with('serviceConflicts', $conflicts)
                ->withErrors(['staff_ids' => 'Nem menthető: a kivett munkatársnak '.count($conflicts).' jövőbeli vizitje van ebből a szolgáltatásból.']);
        }

        $activeChanged = $archived !== ($service->archived_at !== null);
        $this->log($activeChanged ? ($archived ? 'service.restored' : 'service.archived') : 'service.updated', $request, ['service_id' => $service->id]);
        $this->flashSaved(
            $service->name,
            $activeChanged ? $archived : null,
            fn (): int => $this->menu->liveAppointments([$service->id])->count(),
        );

        return to_route('admin.services.index');
    }

    /**
     * Egy elem egy hellyel feljebb vagy lejjebb a testvérei között.
     */
    public function reorder(Request $request): RedirectResponse
    {
        Gate::authorize('reorder', Service::class);

        $request->validate([
            'kind' => ['required', Rule::in(['category', 'service'])],
            'id' => ['required', 'integer'],
            'direction' => ['required', 'integer', Rule::in([-1, 1])],
        ]);

        $node = $request->input('kind') === 'category'
            ? Category::findOrFail($request->integer('id'))
            : Service::findOrFail($request->integer('id'));

        $this->menu->move($node, $request->integer('direction'));
        $this->log('reordered', $request, [$node instanceof Category ? 'category_id' : 'service_id' => $node->id]);

        return to_route('admin.services.index');
    }

    /**
     * Egy szülő elemei a közös sorrendben, a gyerekekkel együtt; az inaktív és az archivált elem is benne van.
     *
     * @param  Collection<array-key, EloquentCollection<int, Category>>  $categories
     * @param  Collection<array-key, EloquentCollection<int, Service>>  $services
     * @return array<int, array<string, mixed>>
     */
    private function branch(int $parentId, Collection $categories, Collection $services): array
    {
        /** @var Collection<int, Category|Service> $nodes */
        $nodes = collect($categories->get($parentId, []))->concat($services->get($parentId, []));

        return ServiceMenu::ordered($nodes)
            ->map(fn (Category|Service $node): array => $node instanceof Category
                ? [
                    'kind' => 'category',
                    'id' => $node->id,
                    'name' => $node->name,
                    'active' => $node->active,
                    'children' => $this->branch($node->id, $categories, $services),
                ]
                : [
                    'kind' => 'service',
                    'id' => $node->id,
                    'name' => $node->name,
                    'durationMin' => $node->duration_min,
                    'visibility' => $node->visibility,
                    'approvalMode' => $node->approval_mode,
                    'staffIds' => $node->staff->modelKeys(),
                    'active' => $node->archived_at === null,
                    'description' => $node->description,
                ])
            ->all();
    }

    /**
     * @param  bool|null  $active  null: nem változott az archiválás; különben az új állapot.
     * @param  callable(): int  $liveCount  Jövőbeli függő vagy visszaigazolt vizitek (csak archiváláskor számol).
     */
    private function flashSaved(string $name, ?bool $active, callable $liveCount): void
    {
        $message = match ($active) {
            null => "Mentve: {$name}",
            true => "Visszaállítva: {$name}.",
            false => ($count = $liveCount()) > 0
                ? "Archiválva: {$name}. A gazdi nem látja; {$count} jövőbeli vizit megmarad."
                : "Archiválva: {$name}. A gazdi nem látja.",
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    /**
     * Napló csak azonosítókkal: szereplő, elem, művelet.
     *
     * @param  array<string, mixed>  $context
     */
    private function log(string $action, Request $request, array $context): void
    {
        Log::info("catalog.{$action}", ['user_id' => $request->user()?->id, ...$context]);
    }
}
