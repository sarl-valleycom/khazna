<?php

namespace App\Data;

use App\Enums\ManagedBy;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class ServiceFiltersData extends Data
{
    public const SORTS = ['name', 'reference', 'client', 'status', 'kind'];

    /** "live" is every status but ended: the default view of what we run. */
    public const STATUSES = ['live', ...ServiceStatus::VALUES_FOR_FILTER];

    public function __construct(
        public string $q = '',
        public string $sort = 'name',
        public string $direction = 'asc',
        public int $perPage = 25,
        public string $kind = '',
        public string $status = 'live',
        public string $assigned = '',
        public ?int $supplier = null,
        public string $managedBy = '',
        public bool $legacy = false,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $sort = self::string($request, 'sort');
        $perPage = $request->integer('per_page', 25);
        $kind = self::string($request, 'kind');
        // No status means the default view; "all" means every status, ended included.
        $status = $request->has('status') ? self::string($request, 'status') : 'live';
        $assigned = self::string($request, 'assigned');
        $managedBy = self::string($request, 'managed_by');
        $supplier = $request->integer('supplier');

        return new self(
            q: trim(self::string($request, 'q')),
            sort: in_array($sort, self::SORTS, true) ? $sort : 'name',
            direction: self::string($request, 'direction') === 'desc' ? 'desc' : 'asc',
            perPage: in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 25,
            kind: in_array($kind, ServiceKind::values(), true) ? $kind : '',
            status: in_array($status, self::STATUSES, true) ? $status : '',
            assigned: $assigned === 'me' || $assigned === 'none' || ctype_digit($assigned) ? $assigned : '',
            supplier: $supplier > 0 ? $supplier : null,
            managedBy: in_array($managedBy, ManagedBy::values(), true) ? $managedBy : '',
            legacy: $request->boolean('legacy'),
        );
    }

    /** A query-string value as text; ?q[]=x must not become a 500. */
    private static function string(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }
}
