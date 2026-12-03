<?php

namespace App\Http\Controllers\Services;

use App\Actions\Services\ClassifyLegacyService;
use App\Data\ServiceKindData;
use App\Data\ServiceTypeOptionData;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\ServiceType;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The classification screen (LEG-02): services brought over from old contracts, one row each. */
class LegacyServiceController extends Controller
{
    public function index(): Response
    {
        $this->authorize('classify', Service::class);

        $services = Service::query()
            ->whereHas('client')
            ->where('is_legacy', true)
            ->with('client:id,name,code')
            ->orderBy(Client::query()->select('name')->whereColumn('clients.id', 'services.client_id')->limit(1))
            ->orderBy('id')
            ->get();

        $items = ContractItem::query()
            ->whereIn('service_id', $services->pluck('id'))
            ->current()
            ->with('contract:id,cycle,starts_on,status')
            ->orderBy('id')
            ->get()
            ->groupBy('service_id');

        return Inertia::render('services/Classify', [
            'rows' => $services->map(function (Service $service) use ($items): array {
                $lines = $items->get($service->id, collect());
                $line = $lines->first();

                return [
                    'id' => $service->id,
                    'reference' => $service->reference,
                    'name' => $service->name,
                    'statusLabel' => $service->status->label(),
                    'clientId' => $service->client_id,
                    'clientName' => $service->client->name ?? '',
                    'amountCents' => $line?->amount_cents,
                    'amountFormatted' => $line === null ? null : Money::fromCents($line->amount_cents)->format(),
                    'cycleLabel' => $line?->contract?->cycle->label(),
                    'anchorOn' => $line?->contract?->starts_on->toDateString(),
                    'contractId' => $line?->contract_id,
                    'splittable' => $lines->count() === 1 && $service->status === ServiceStatus::Active,
                ];
            })->values()->all(),
            'types' => ServiceType::query()->where('active', true)->ordered()->get()
                ->map(fn (ServiceType $type): ServiceTypeOptionData => ServiceTypeOptionData::fromType($type))->values()->all(),
            'kinds' => ServiceKindData::forAll(),
        ]);
    }

    /** Saves every row that has a type; the others wait for later. All or nothing. */
    public function store(Request $request, ClassifyLegacyService $classify): RedirectResponse
    {
        $this->authorize('classify', Service::class);

        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.service_id' => ['required', 'integer'],
            'rows.*.parts' => ['required', 'array', 'min:1', 'max:10'],
            'rows.*.parts.*.service_type_id' => ['required', 'integer'],
            'rows.*.parts.*.name' => ['nullable', 'string', 'max:255'],
            'rows.*.parts.*.target' => ['nullable', 'string', 'max:255'],
            'rows.*.parts.*.amount_cents' => ['nullable', 'integer', 'min:1', 'max:99999999999999'],
        ], [
            'rows.required' => __('Choose a product for at least one row.'),
            'rows.*.parts.*.service_type_id.required' => __('Choose a product from the catalog.'),
        ]);

        $actor = $this->actor($request);

        $count = DB::transaction(function () use ($validated, $classify, $actor): int {
            foreach ($validated['rows'] as $index => $row) {
                $service = Service::query()->whereHas('client')->findOrFail((int) $row['service_id']);
                $classify->handle($actor, $service, array_values(array_map(fn (array $part): array => [
                    'service_type_id' => (int) $part['service_type_id'],
                    'name' => $part['name'] ?? null,
                    'target' => $part['target'] ?? null,
                    'amount_cents' => isset($part['amount_cents']) ? (int) $part['amount_cents'] : null,
                ], $row['parts'])), "rows.{$index}");
            }

            return count($validated['rows']);
        });

        return back(303)->with('success', trans_choice('{1} One service classified.|[2,*] :count services classified.', $count));
    }
}
