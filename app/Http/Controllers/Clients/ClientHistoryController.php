<?php

namespace App\Http\Controllers\Clients;

use App\Actions\History\ImportPastPayments;
use App\Actions\History\RecordHistoryMilestone;
use App\Enums\DatePrecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\History\HistoryMilestoneRequest;
use App\Http\Requests\History\PastPaymentsRequest;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Due;
use App\Support\AlgerianDate;
use App\Support\BillingPeriod;
use App\Support\CycleArithmetic;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What happened before Khazna: past events and past payments. */
class ClientHistoryController extends Controller
{
    public function storeMilestone(HistoryMilestoneRequest $request, Client $client, RecordHistoryMilestone $record): RedirectResponse
    {
        $this->authorize('annotate', $client);

        $validated = $request->validated();
        $record->handle(
            $this->actor($request),
            $client,
            $validated['title'],
            $validated['description'] ?? null,
            $validated['date'],
            DatePrecision::from($validated['precision']),
        );

        return back(303)->with('success', __('Past event added.'));
    }

    /**
     * The periods of a recurring contract from a chosen start up to today, marking those
     * already in Khazna, so the form can offer the rest with the contract's amount.
     */
    public function pastPeriods(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize('update', $contract);
        $this->authorize('recordHistory', Due::class);

        $today = AlgerianDate::today();
        $years = min(15, max(1, $request->integer('years', 5)));
        $months = $contract->cycle->months();

        if ($months <= 0) {
            return response()->json(['periods' => []]);
        }

        // Step back whole cycles from the period running today.
        $current = BillingPeriod::currentStart($contract, $today) ?? $contract->starts_on;
        $steps = intdiv($years * 12, $months);
        $from = CycleArithmetic::addMonths($contract->starts_on, (intdiv(($current->year - $contract->starts_on->year) * 12 + ($current->month - $contract->starts_on->month), $months) - $steps) * $months);

        $recorded = Due::query()
            ->where('contract_id', $contract->id)
            ->get(['period', 'status'])
            ->keyBy(fn (Due $due): string => (string) $due->period?->toDateString());

        $periods = array_map(fn (CarbonImmutable $start): array => [
            'period' => $start->toDateString(),
            'periodEnd' => BillingPeriod::endOf($contract, $start)->toDateString(),
            'recorded' => $recorded->has($start->toDateString()),
            'status' => $recorded->get($start->toDateString())?->status->label(),
        ], BillingPeriod::startsBetween($contract, $from, $today));

        return response()->json([
            'periods' => $periods,
            'amountCents' => $contract->amount_cents,
            'amountFormatted' => Money::fromCents($contract->amount_cents)->format(),
        ]);
    }

    public function importPastPayments(PastPaymentsRequest $request, Contract $contract, ImportPastPayments $import): RedirectResponse
    {
        $this->authorize('update', $contract);
        $this->authorize('recordHistory', Due::class);

        $result = $import->handle($this->actor($request), $contract, array_values($request->validated('rows')));

        return back(303)->with('success', trans_choice(
            '{0} Nothing new to record.|{1} One past payment recorded.|[2,*] :count past payments recorded.',
            $result['recorded'],
        ));
    }
}
