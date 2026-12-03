<?php

namespace App\Http\Controllers\Contracts;

use App\Actions\Contracts\RecordCurrentPeriod;
use App\Enums\CurrentPeriodStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contracts\CurrentPeriodsRequest;
use App\Models\Contract;
use App\Models\Due;
use App\Queries\CurrentPeriodOnboardingQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Periods before Khazna": for each subscription entered after its current period began,
 * the owner or finance says whether that period was paid before Khazna or is still owed.
 */
class CurrentPeriodController extends Controller
{
    public function index(Request $request, CurrentPeriodOnboardingQuery $query): Response
    {
        $this->authorize('recordHistory', Due::class);

        return Inertia::render('contracts/CurrentPeriods', [
            'rows' => $query->handle($this->actor($request)),
        ]);
    }

    public function store(CurrentPeriodsRequest $request, RecordCurrentPeriod $record): RedirectResponse
    {
        $this->authorize('recordHistory', Due::class);

        $actor = $this->actor($request);
        $rows = array_values($request->validated('rows'));

        $contracts = Contract::query()
            ->visibleTo($actor)
            ->whereKey(array_column($rows, 'contract_id'))
            ->get()
            ->keyBy('id');

        DB::transaction(function () use ($rows, $contracts, $actor, $record): void {
            foreach ($rows as $index => $row) {
                $contract = $contracts->get((int) $row['contract_id']);

                if ($contract === null || ! $actor->can('update', $contract)) {
                    throw ValidationException::withMessages([
                        "rows.$index.status" => __('This contract is not available to you.'),
                    ]);
                }

                try {
                    $record->handle($actor, $contract, CurrentPeriodStatus::from($row['status']), null, $row['paid_on'] ?? null);
                } catch (ValidationException $exception) {
                    // Point the message at the row it belongs to, so the screen can show it there.
                    throw ValidationException::withMessages([
                        "rows.$index.status" => $contract->partyName().': '.collect($exception->errors())->flatten()->first(),
                    ]);
                }
            }
        });

        return to_route('contracts.current-periods', status: 303)->with('success', trans_choice(
            '{1} One period recorded.|[2,*] :count periods recorded.',
            count($rows),
        ));
    }
}
