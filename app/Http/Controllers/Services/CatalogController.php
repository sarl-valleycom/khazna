<?php

namespace App\Http\Controllers\Services;

use App\Enums\Cycle;
use App\Enums\ServiceKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Services\ServiceTypeRequest;
use App\Models\ServiceType;
use App\Models\Supplier;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The service catalog (CAT-03): the products of each kind and the defaults they bring. */
class CatalogController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', ServiceType::class);

        $types = ServiceType::query()
            ->withCount(['services' => fn ($query) => $query->whereHas('client')])
            ->with('defaultSupplier:id,name')
            ->ordered()
            ->get();

        return Inertia::render('catalog/Index', [
            'types' => $types->map(fn (ServiceType $type): array => [
                'id' => $type->id,
                'kind' => $type->kind->value,
                'kindLabel' => $type->kind->label(),
                'name' => $type->name,
                'description' => $type->description,
                'defaultCycle' => $type->default_cycle?->value,
                'defaultCycleLabel' => $type->default_cycle?->label(),
                'defaultUnitAmountCents' => $type->default_unit_amount_cents,
                'defaultUnitAmountFormatted' => $type->default_unit_amount_cents === null ? null : Money::fromCents($type->default_unit_amount_cents)->format(),
                'unitLabel' => $type->unit_label,
                'defaultSupplierId' => $type->default_supplier_id,
                'defaultSupplierName' => $type->defaultSupplier?->name,
                'warrantyMonths' => $type->warranty_months,
                'active' => $type->active,
                'legacy' => self::isLegacy($type),
                'servicesCount' => (int) $type->getAttribute('services_count'),
            ])->values()->all(),
            'kinds' => array_map(fn (ServiceKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], ServiceKind::cases()),
            'cycles' => array_map(fn (Cycle $cycle): array => ['value' => $cycle->value, 'label' => $cycle->label()], [Cycle::Monthly, Cycle::Quarterly, Cycle::Yearly]),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Supplier $supplier): array => ['id' => $supplier->id, 'name' => $supplier->name])->all(),
        ]);
    }

    public function store(ServiceTypeRequest $request): RedirectResponse
    {
        $this->authorize('create', ServiceType::class);

        $validated = $request->validated();

        ServiceType::query()->create([
            ...$validated,
            'active' => $validated['active'] ?? true,
            'position' => (int) ServiceType::query()->max('position') + 1,
        ]);

        return back(303)->with('success', __('Added to the catalog.'));
    }

    public function update(ServiceTypeRequest $request, ServiceType $serviceType): RedirectResponse
    {
        $this->authorize('update', $serviceType);

        $validated = $request->validated();

        // Old contracts' services wait under this entry until they are classified: it stays as it is.
        if (self::isLegacy($serviceType) && (($validated['name'] ?? $serviceType->name) !== $serviceType->name || ($validated['active'] ?? false) === true)) {
            return back(303)->with('error', __('This entry holds services brought over from old contracts. It cannot be renamed or offered for new services.'));
        }

        // A deactivated entry stays on its services and leaves the create form (CAT-04).
        $serviceType->update($validated);

        return back(303)->with('success', __('Catalog updated.'));
    }

    /**
     * Move an entry one place up or down among the products of its kind: the catalog and the
     * service form list them by kind, so that is the order a person sees.
     */
    public function move(Request $request, ServiceType $serviceType): RedirectResponse
    {
        $this->authorize('update', $serviceType);

        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        DB::transaction(function () use ($serviceType, $direction): void {
            $ordered = ServiceType::query()->ordered()->lockForUpdate()->get()->values()->all();
            // Places in the whole list held by this kind, in order.
            $places = array_keys(array_filter($ordered, fn (ServiceType $type): bool => $type->kind === $serviceType->kind));
            $index = array_search($serviceType->id, array_map(fn (ServiceType $type): int => $type->id, $ordered), true);
            $at = array_search($index, $places, true);
            $neighbour = $at === false ? null : ($places[$direction === 'up' ? $at - 1 : $at + 1] ?? null);

            // Already first or last of its kind.
            if ($index === false || $neighbour === null) {
                return;
            }

            [$ordered[$index], $ordered[$neighbour]] = [$ordered[$neighbour], $ordered[$index]];

            // Renumber all: older rows may share a position.
            foreach (array_values($ordered) as $position => $type) {
                if ($type->position !== $position + 1) {
                    $type->update(['position' => $position + 1]);
                }
            }
        });

        return back(303);
    }

    private static function isLegacy(ServiceType $type): bool
    {
        return $type->kind === ServiceKind::Other && $type->name === ServiceType::LEGACY_NAME;
    }
}
