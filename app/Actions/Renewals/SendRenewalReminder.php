<?php

namespace App\Actions\Renewals;

use App\Actions\Dues\BuildDueReminder;
use App\Enums\Language;
use App\Enums\RenewalState;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Setting;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\Money;
use App\Support\PaidThrough;
use App\Support\Renewals\RenewalLadder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The renewal reminder (REN-04, REN-05): the payment reminder's WhatsApp link and log, with the
 * renewal message for where the ladder stands (before the date, on the day, after it) in the
 * language of whoever receives it. Sending it counts as telling the client.
 */
class SendRenewalReminder
{
    public function __construct(
        private readonly LocateRenewal $locate,
        private readonly BuildDueReminder $build,
    ) {}

    /** @return array{url: string, message: string} */
    public function handle(User $actor, Contract $contract, string $renewalOn): array
    {
        return DB::transaction(function () use ($actor, $contract, $renewalOn): array {
            $due = $this->locate->due($contract, $renewalOn);
            $on = CarbonImmutable::parse($renewalOn, 'Africa/Algiers');
            $phase = RenewalLadder::phase($on, AlgerianDate::today());
            $paidThrough = PaidThrough::forContract($contract);
            $symbol = (string) Setting::current(Setting::CURRENCY_LABEL, (string) config('khazna.currency_symbol'));

            $link = $this->build->handle(
                $actor,
                $due,
                fn (?Language $language): string => RenewalLadder::template($phase, $language),
                [
                    '{services}' => $this->services($contract),
                    '{amount}' => Money::fromCents($due->remainingCents(), 'DZD', $symbol)->format(),
                    '{renewal_date}' => $on->format('d/m/Y'),
                    '{paid_through}' => $paidThrough?->format('d/m/Y') ?? $on->subDay()->format('d/m/Y'),
                ],
            );

            if ($due->renewal_state === null) {
                $due->forceFill(['renewal_state' => RenewalState::Notified, 'renewal_state_at' => AlgerianDate::now()->utc()])->save();
            }

            return $link;
        });
    }

    /** What the contract pays for, as the client knows it: its services' names, else its title. */
    private function services(Contract $contract): string
    {
        $names = ContractItem::query()
            ->where('contract_id', $contract->id)
            ->current()
            ->whereNotNull('service_id')
            ->with('service:id,name')
            ->orderBy('position')
            ->get()
            ->map(fn (ContractItem $item): ?string => $item->service?->name)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($names !== []) {
            return implode(', ', $names);
        }

        return $contract->displayName();
    }
}
