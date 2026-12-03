<?php

namespace App\Support\Legacy;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Brings contracts from before services into the new model (architecture 12, steps 5 and 6;
 * LEG-01): each contract gets one line carrying its whole amount, and each client contract a
 * "legacy" service for that line, waiting to be classified. Uses the query builder only, so
 * it behaves the same whenever the migration runs. Safe to run twice: a contract that already
 * has lines is left alone. Aborts, changing nothing, if any contract amount would differ.
 * Dues, payments and the ledger are not touched.
 */
final class LegacyServices
{
    /** @return array{services: int, lines: int} */
    public static function run(): array
    {
        $typeId = DB::table('service_types')->where('kind', 'other')->where('name', 'Legacy subscription')->value('id');

        if ($typeId === null) {
            throw new RuntimeException('The "Legacy subscription" catalog entry is missing.');
        }

        $before = DB::table('contracts')->orderBy('id')->pluck('amount_cents', 'id')->map(fn ($amount): int => (int) $amount)->all();

        return DB::transaction(function () use ($typeId, $before): array {
            $now = now();
            $services = 0;
            $lines = 0;

            $contracts = DB::table('contracts')
                ->leftJoin('clients', 'clients.id', '=', 'contracts.client_id')
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('contract_items')->whereColumn('contract_items.contract_id', 'contracts.id'))
                ->orderBy('contracts.id')
                ->get(['contracts.*', 'clients.name as client_name']);

            foreach ($contracts as $contract) {
                $serviceId = null;
                $label = $contract->title ?? match ($contract->type) {
                    'saas_renewal' => 'SaaS renewal',
                    'custom_project' => 'Custom project',
                    'recurring_cost' => 'Recurring cost',
                    default => 'Contract',
                };

                if ($contract->client_id !== null) {
                    [$status, $changedOn] = match ($contract->status) {
                        'paused' => ['suspended', substr((string) $contract->updated_at, 0, 10)],
                        'canceled' => ['ended', substr((string) ($contract->ends_on ?? $contract->updated_at), 0, 10)],
                        default => ['active', null],
                    };

                    $serviceId = DB::table('services')->insertGetId([
                        'client_id' => $contract->client_id,
                        'service_type_id' => $typeId,
                        'kind' => 'other',
                        'name' => $label.' – '.($contract->client_name ?? 'client'),
                        'status' => $status,
                        'end_reason' => $status === 'ended' ? 'other' : null,
                        'managed_by' => 'us',
                        'ordered_on' => $contract->starts_on,
                        'activated_on' => $contract->starts_on,
                        'suspended_on' => $status === 'suspended' ? $changedOn : null,
                        'ended_on' => $status === 'ended' ? $changedOn : null,
                        'is_legacy' => true,
                        'description' => 'Brought over from contract #'.$contract->id.'. Classify it to say what it really is.',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    DB::table('services')->where('id', $serviceId)->update(['reference' => sprintf('S-%04d', $serviceId)]);
                    DB::table('service_status_changes')->insert([
                        'service_id' => $serviceId,
                        'from_status' => null,
                        'to_status' => 'active',
                        'effective_on' => $contract->starts_on,
                        'created_at' => $now,
                    ]);

                    if ($status !== 'active') {
                        DB::table('service_status_changes')->insert([
                            'service_id' => $serviceId,
                            'from_status' => 'active',
                            'to_status' => $status,
                            'end_reason' => $status === 'ended' ? 'other' : null,
                            'reason' => 'The contract was '.$contract->status.' before services existed.',
                            'effective_on' => $changedOn,
                            'created_at' => $now,
                        ]);
                    }

                    $services++;
                }

                DB::table('contract_items')->insert([
                    'contract_id' => $contract->id,
                    'service_id' => $serviceId,
                    'description' => $label,
                    'quantity' => 1,
                    'unit_amount_cents' => $contract->amount_cents,
                    'amount_cents' => $contract->amount_cents,
                    'starts_on' => $contract->starts_on,
                    'position' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $lines++;
            }

            self::assertAmountsUnchanged($before);

            return ['services' => $services, 'lines' => $lines];
        });
    }

    /**
     * Every contract keeps its amount, and every contract's lines add up to it.
     *
     * @param  array<int, int>  $before
     */
    private static function assertAmountsUnchanged(array $before): void
    {
        $after = DB::table('contracts')->orderBy('id')->pluck('amount_cents', 'id')->map(fn ($amount): int => (int) $amount)->all();

        if ($after !== $before) {
            throw new RuntimeException('A contract amount changed while bringing contracts into services. Nothing was saved.');
        }

        $sums = DB::table('contract_items')->groupBy('contract_id')->selectRaw('contract_id, SUM(amount_cents) AS total')->pluck('total', 'contract_id');

        foreach ($after as $id => $amount) {
            if (isset($sums[$id]) && (int) $sums[$id] !== $amount) {
                throw new RuntimeException("The lines of contract #{$id} do not add up to its amount. Nothing was saved.");
            }
        }
    }
}
