<?php

namespace App\Http\Controllers\Renewals;

use App\Actions\Renewals\DeclineRenewal;
use App\Actions\Renewals\RecordRenewalAnswer;
use App\Actions\Renewals\SendRenewalReminder;
use App\Data\DeclinedRenewalData;
use App\Data\RenewalRowData;
use App\Enums\Capability;
use App\Enums\RenewalDeclineReason;
use App\Enums\RenewalState;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Due;
use App\Models\User;
use App\Queries\RenewalQuery;
use App\Support\AlgerianDate;
use App\Support\Renewals\Renewal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The renewals page (REN-02) and what can be done on a renewal (REN-04). */
class RenewalController extends Controller
{
    private const TABS = [
        'overdue' => 'Overdue',
        'this_month' => 'This month',
        'next_month' => 'Next month',
        'later' => 'Up to 90 days',
        'declined' => 'Declined',
    ];

    public function index(Request $request, RenewalQuery $renewals): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->hasCapability(Capability::BillingView), 403);

        $today = AlgerianDate::today();
        $upcoming = $renewals->upcoming($actor, $today);
        $declined = $renewals->declined($actor, $today);
        $contactOnly = $request->boolean('contact');

        $requested = (string) $request->query('tab', '');
        $tab = array_key_exists($requested, self::TABS) ? $requested : ($contactOnly ? 'all' : $this->firstTab($upcoming, $today));

        $counts = $upcoming->countBy(fn (Renewal $renewal): string => $renewal->tab($today))->all();
        $tabs = [];

        foreach (self::TABS as $value => $label) {
            $tabs[] = ['value' => $value, 'label' => $label, 'count' => $value === 'declined' ? $declined->count() : (int) ($counts[$value] ?? 0)];
        }

        $rows = $upcoming
            ->filter(fn (Renewal $renewal): bool => ($tab === 'all' || $renewal->tab($today) === $tab) && (! $contactOnly || $renewal->toContact))
            ->map(fn (Renewal $renewal): RenewalRowData => RenewalRowData::fromRenewal($renewal, $actor, $today))
            ->values()
            ->all();

        return Inertia::render('renewals/Index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'contactOnly' => $contactOnly,
            'toContactCount' => $upcoming->filter(fn (Renewal $renewal): bool => $renewal->toContact)->count(),
            'rows' => $tab === 'declined' ? [] : $rows,
            'declined' => $tab === 'declined' ? $declined->map(fn (Due $due): DeclinedRenewalData => DeclinedRenewalData::fromDue($due))->values()->all() : [],
            'declineReasons' => collect(RenewalDeclineReason::cases())
                ->map(fn (RenewalDeclineReason $reason): array => ['value' => $reason->value, 'label' => $reason->label()])
                ->all(),
            'today' => $today->toDateString(),
        ]);
    }

    public function remind(Request $request, Contract $contract, SendRenewalReminder $send): JsonResponse
    {
        $actor = $this->actor($request);
        $this->authorizeRenewal($actor, $contract);

        return response()->json($send->handle($actor, $contract, $this->renewalOn($request)));
    }

    public function answer(Request $request, Contract $contract, RecordRenewalAnswer $record): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizeRenewal($actor, $contract);

        $data = $request->validate([
            'renewal_on' => ['required', 'date_format:Y-m-d'],
            'state' => ['required', Rule::in([RenewalState::Notified->value, RenewalState::Confirmed->value])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $state = RenewalState::from($data['state']);

        $record->handle($actor, $contract, $data['renewal_on'], $state, $data['note'] ?? null);

        return back()->with('success', $state === RenewalState::Confirmed ? __('Renewal confirmed.') : __('Marked as notified.'));
    }

    public function decline(Request $request, Contract $contract, DeclineRenewal $decline): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizeRenewal($actor, $contract);
        $this->authorize('changeStatus', $contract);

        $data = $request->validate([
            'renewal_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', Rule::enum(RenewalDeclineReason::class)],
            'note' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->input('reason') === RenewalDeclineReason::Other->value)],
        ]);

        $result = $decline->handle($actor, $contract, $data['renewal_on'], RenewalDeclineReason::from($data['reason']), $data['note'] ?? null);

        $messages = [$result['services'] === []
            ? __('Renewal declined. The contract is canceled.')
            : __('Renewal declined. :services will end on :date.', [
                'services' => implode(', ', $result['services']),
                'date' => AlgerianDate::toAlgiers($result['ends_on'])->format('d M Y'),
            ])];

        if ($result['kept'] !== []) {
            $messages[] = __(':services stay live: ending them needs someone who manages services.', ['services' => implode(', ', $result['kept'])]);
        }

        return back()->with('success', implode(' ', $messages));
    }

    private function authorizeRenewal(User $actor, Contract $contract): void
    {
        $this->authorize('view', $contract);
        abort_if($contract->client_id === null, 404);
    }

    private function renewalOn(Request $request): string
    {
        return $request->validate(['renewal_on' => ['required', 'date_format:Y-m-d']])['renewal_on'];
    }

    /** @param Collection<int, Renewal> $upcoming */
    private function firstTab(Collection $upcoming, CarbonImmutable $today): string
    {
        foreach (['overdue', 'this_month', 'next_month', 'later'] as $tab) {
            if ($upcoming->contains(fn (Renewal $renewal): bool => $renewal->tab($today) === $tab)) {
                return $tab;
            }
        }

        return 'this_month';
    }
}
