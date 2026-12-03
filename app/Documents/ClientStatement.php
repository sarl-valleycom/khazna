<?php

namespace App\Documents;

use App\Enums\PaymentMethod;
use App\Models\Client;
use App\Models\Due;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a client was billed and what they paid in a period, with the totals.
 * Every amount stays in integer centimes until the page prints it.
 *
 * Dues listed are the money-in dues of the client that fall due in the period
 * (not canceled). Payments listed are the ones received in the period and not
 * reversed, whichever due they were for.
 */
class ClientStatement
{
    /**
     * @return array{
     *     client: Client,
     *     from: CarbonImmutable,
     *     to: CarbonImmutable,
     *     dues: Collection<int, Due>,
     *     payments: Collection<int, Payment>,
     *     earlierPayments: Collection<int, Payment>,
     *     earlierCents: int,
     *     dueCents: int,
     *     paidDuesCents: int,
     *     remainingOnDuesCents: int,
     *     receivedCents: int,
     *     totalOutstandingCents: int,
     * }
     */
    public function build(Client $client, User $viewer, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dues = Due::query()
            ->visibleTo($viewer)
            ->where('client_id', $client->id)
            ->where('status', '!=', 'canceled')
            ->whereNotNull('due_on')
            ->whereDate('due_on', '>=', $from->toDateString())
            ->whereDate('due_on', '<=', $to->toDateString())
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        // The statement goes to the client, so it lists every payment on the client's dues,
        // whichever office's account received it; otherwise the "paid" figures of the dues
        // table would not add up. It shows no account, so no office's accounts are exposed.
        $payments = Payment::query()
            ->notReversed()
            ->whereHas('due', fn ($due) => $due->visibleTo($viewer)->where('client_id', $client->id))
            ->whereDate('paid_on', '>=', $from->toDateString())
            ->whereDate('paid_on', '<=', $to->toDateString())
            ->with('due:id,description,period,due_on,kind')
            ->orderBy('paid_on')
            ->orderBy('id')
            ->get();

        $openDues = Due::query()
            ->visibleTo($viewer)
            ->where('client_id', $client->id)
            ->whereIn('status', ['pending', 'partial'])
            ->get(['amount_due_cents', 'amount_paid_cents']);

        // Payments recorded from before Khazna existed are history, not money received in
        // the period: they get their own table.
        $earlier = $payments->filter(fn (Payment $payment): bool => $payment->method === PaymentMethod::Historical)->values();
        $payments = $payments->reject(fn (Payment $payment): bool => $payment->method === PaymentMethod::Historical)->values();

        return [
            'client' => $client,
            'from' => $from,
            'to' => $to,
            'dues' => $dues,
            'payments' => $payments,
            'earlierPayments' => $earlier,
            'earlierCents' => (int) $earlier->sum('amount_cents'),
            'dueCents' => (int) $dues->sum('amount_due_cents'),
            'paidDuesCents' => (int) $dues->sum('amount_paid_cents'),
            'remainingOnDuesCents' => (int) $dues->sum(fn (Due $due): int => $due->remainingCents()),
            'receivedCents' => (int) $payments->sum('amount_cents'),
            'totalOutstandingCents' => (int) $openDues->sum(fn (Due $due): int => max(0, $due->amount_due_cents - $due->amount_paid_cents)),
        ];
    }
}
