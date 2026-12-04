<?php

namespace App\Queries;

use App\Data\ClientFiltersData;
use App\Enums\Direction;
use App\Enums\DueStatus;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ClientIndexQuery
{
    /** A phone used by this many clients or more is a placeholder, not a real number. */
    public const PLACEHOLDER_THRESHOLD = 3;

    /**
     * The screen's page of clients.
     *
     * @return LengthAwarePaginator<int, Client>
     */
    public function handle(ClientFiltersData $filters, ?User $viewer = null): LengthAwarePaginator
    {
        return $this->query($filters, $viewer)->with('tags')->paginate($filters->perPage)->withQueryString();
    }

    /**
     * Every client the filters match, in the screen's order. The Excel export
     * walks this same builder, so what is exported is exactly what is shown.
     * Clients are shared, so every user gets the same list; only the money
     * columns depend on the viewer.
     *
     * @return Builder<Client>
     */
    public function query(ClientFiltersData $filters, ?User $viewer = null): Builder
    {
        $query = Client::query()->select('clients.*');

        if ($viewer?->can('view-billing') === true) {
            $open = fn () => DB::table('dues')
                ->whereColumn('dues.client_id', 'clients.id')
                ->whereNull('dues.deleted_at')
                ->where('dues.direction', Direction::In->value)
                ->whereIn('dues.status', [DueStatus::Pending->value, DueStatus::Partial->value]);

            $query->selectSub($open()->selectRaw('COALESCE(SUM(dues.amount_due_cents - dues.amount_paid_cents), 0)'), 'open_balance_cents')
                ->selectSub($open()->selectRaw('MIN(dues.due_on)'), 'next_due_on');
        }

        $query->selectSub(
            DB::table('interactions')->whereColumn('interactions.client_id', 'clients.id')->whereNull('interactions.deleted_at')->selectRaw('MAX(interactions.occurred_at)'),
            'last_interaction_at',
        );

        // NIFs are only for those who may read them: anyone else finding or filtering clients by
        // one would learn whose it is, or which companies have none.
        $legal = $viewer?->can('viewLegal', Client::class) === true;

        if ($filters->q !== '') {
            $this->search($query, $filters->q, $legal);
        }

        $query
            ->when($filters->lifecycle !== '', fn (Builder $query) => $query->where('lifecycle', $filters->lifecycle))
            ->when($filters->tag !== null, fn (Builder $query) => $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($filters->tag)))
            ->when($filters->wilaya !== '', fn (Builder $query) => $query->where('wilaya', $filters->wilaya))
            ->when($filters->source !== '', fn (Builder $query) => $query->where('source', $filters->source));

        match ($filters->missing) {
            'phone' => $this->withoutRealPhone($query),
            'contacts' => $query->whereDoesntHave('contacts', fn (Builder $contacts) => $contacts->whereNull('left_on')),
            'nif' => $legal ? $query->where('kind', 'company')->where(fn (Builder $nif) => $nif->whereNull('nif')->orWhere('nif', '')) : null,
            default => null,
        };

        $direction = $filters->direction === 'desc' ? 'desc' : 'asc';

        // The id makes the order unique, so paging and chunked exports never skip or repeat a row.
        return $query->orderBy('clients.'.$filters->sort, $direction)->orderBy('clients.id');
    }

    /**
     * Clients with no phone, or one that several clients share (made up to fill the form).
     *
     * @param  Builder<Client>  $query
     */
    public function withoutRealPhone(Builder $query): void
    {
        $query->where(fn (Builder $phone) => $phone
            ->whereNull('clients.phone')
            ->orWhereIn('clients.phone', self::placeholderPhones()));
    }

    public static function placeholderPhones(): \Illuminate\Database\Query\Builder
    {
        return DB::table('clients', 'shared')
            ->select('shared.phone')
            ->whereNotNull('shared.phone')
            ->whereNull('shared.deleted_at')
            ->groupBy('shared.phone')
            ->havingRaw('COUNT(*) >= ?', [self::PLACEHOLDER_THRESHOLD]);
    }

    /**
     * Name, code, legal name, phone, NIF (when the viewer may read it), or a contact's name or phone.
     *
     * @param  Builder<Client>  $query
     */
    private function search(Builder $query, string $search, bool $byNif): void
    {
        $term = '%'.addcslashes($search, '\\%_').'%';
        $digits = preg_replace('/\D/', '', $search) ?? '';
        $digits = ltrim($digits, '0');

        // "C-0012" is a client code, not a number: its digits would match every phone with "12" in it.
        if (preg_match('/^c-?\d+$/i', $search) === 1) {
            $digits = '';
        }

        $query->where(function (Builder $query) use ($term, $digits, $byNif): void {
            $query->where('clients.name', 'like', $term)
                ->orWhere('clients.code', 'like', $term)
                ->orWhere('clients.legal_name', 'like', $term)
                ->orWhereHas('contacts', fn (Builder $contacts) => $contacts->where('name', 'like', $term));

            if ($digits !== '') {
                $query->orWhere('clients.phone', 'like', '%'.$digits.'%')
                    ->when($byNif, fn (Builder $query) => $query->orWhere('clients.nif', 'like', '%'.$digits.'%'))
                    ->orWhereHas('contacts', fn (Builder $contacts) => $contacts->where('phone', 'like', '%'.$digits.'%'));
            }
        });
    }
}
