<?php

namespace App\Http\Controllers\Vault;

use App\Enums\CredentialAction;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Credential;
use App\Models\CredentialAccessLog;
use App\Models\User;
use App\Support\AlgerianDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Who revealed, changed or was refused which secret, and when (VLT-12): vault.audit only. */
class AccessLogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $this->authorize('audit', Credential::class);

        $user = $request->integer('user') ?: null;
        $credential = $request->integer('credential') ?: null;
        $client = $request->integer('client') ?: null;
        $action = CredentialAction::tryFrom((string) $request->query('action'));
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));
        $page = max(1, $request->integer('page', 1));
        // The table's own choice of 10, 25 or 50 rows; 10 when none is given, as it assumes.
        $perPage = in_array($request->integer('per_page', 10), [10, 25, 50], true) ? $request->integer('per_page', 10) : 10;

        $query = CredentialAccessLog::query()
            ->with(['user:id,name', 'credential' => fn ($query) => $query->select(['id', 'client_id', 'service_id', 'label', 'kind', 'deleted_at'])
                ->with(['client' => fn ($query) => $query->withTrashed()->select(['id', 'name']), 'service:id,name'])])
            ->when($user !== null, fn (Builder $query): Builder => $query->where('user_id', $user))
            ->when($credential !== null, fn (Builder $query): Builder => $query->where('credential_id', $credential))
            ->when($client !== null, fn (Builder $query): Builder => $query->whereIn(
                'credential_id',
                Credential::withTrashed()->select('id')->where('client_id', $client),
            ))
            ->when($action !== null, fn (Builder $query): Builder => $query->where('action', $action?->value))
            ->when($from !== null, fn (Builder $query): Builder => $query->where('created_at', '>=', AlgerianDate::startOfDayUtc((string) $from)))
            ->when($to !== null, fn (Builder $query): Builder => $query->where('created_at', '<=', AlgerianDate::endOfDayUtc((string) $to)))
            ->latest('id');

        $total = (clone $query)->count();

        $rows = $query->forPage($page, $perPage)->get()->map(fn (CredentialAccessLog $log): array => [
            'id' => $log->id,
            'at' => $log->created_at->toIso8601String(),
            'user' => $log->user?->name,
            'action' => $log->action->value,
            'actionLabel' => $log->action->label(),
            'denial' => $log->denial?->label(),
            'reason' => $log->reason,
            'credentialId' => $log->credential_id,
            'credential' => $log->credential?->label,
            'removed' => $log->credential?->deleted_at !== null,
            'clientId' => $log->credential?->client_id,
            'client' => $log->credential?->client?->name,
            'serviceId' => $log->credential?->service_id,
            'service' => $log->credential?->service?->name,
            'ip' => $log->ip,
        ])->all();

        $clientIds = Credential::withTrashed()->distinct()->pluck('client_id');

        return Inertia::render('vault/AccessLog', [
            'rows' => $rows,
            'total' => $total,
            'currentPage' => $page,
            'perPage' => $perPage,
            'filters' => [
                'user' => $user,
                'credential' => $credential,
                'client' => $client,
                'action' => $action?->value,
                'from' => $from,
                'to' => $to,
            ],
            'users' => User::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user): array => ['value' => (string) $user->id, 'label' => $user->name])->all(),
            'clients' => Client::withTrashed()->whereKey($clientIds)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Client $client): array => ['value' => (string) $client->id, 'label' => $client->name])->all(),
            'credentials' => Credential::withTrashed()
                ->when($client !== null, fn (Builder $query): Builder => $query->where('client_id', $client))
                ->orderBy('label')
                ->get(['id', 'label', 'deleted_at'])
                ->map(fn (Credential $credential): array => [
                    'value' => (string) $credential->id,
                    'label' => $credential->label.($credential->deleted_at !== null ? ' (removed)' : ''),
                ])->all(),
            'actions' => array_map(fn (CredentialAction $action): array => ['value' => $action->value, 'label' => $action->label()], CredentialAction::cases()),
        ]);
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
