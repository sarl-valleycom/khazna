<?php

namespace App\Data;

use App\Enums\ClientLifecycle;
use App\Enums\ClientSource;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class ClientFiltersData extends Data
{
    public const SORTS = ['name', 'code', 'lifecycle', 'created_at'];

    /** What can be missing: the Data quality page links here with one of these. */
    public const MISSING = ['phone', 'contacts', 'nif'];

    public function __construct(
        public string $q = '',
        public string $sort = 'name',
        public string $direction = 'asc',
        public int $perPage = 10,
        public string $lifecycle = '',
        public ?int $tag = null,
        public string $wilaya = '',
        public string $source = '',
        public string $missing = '',
    ) {}

    public static function fromRequest(Request $request): self
    {
        $sort = self::string($request, 'sort');
        $perPage = $request->integer('per_page', 10);
        $lifecycle = self::string($request, 'lifecycle');
        $source = self::string($request, 'source');
        $missing = self::string($request, 'missing');
        $tag = $request->integer('tag');

        return new self(
            q: trim(self::string($request, 'q')),
            sort: in_array($sort, self::SORTS, true) ? $sort : 'name',
            direction: self::string($request, 'direction') === 'desc' ? 'desc' : 'asc',
            perPage: in_array($perPage, [10, 25, 50], true) ? $perPage : 10,
            lifecycle: in_array($lifecycle, ClientLifecycle::values(), true) ? $lifecycle : '',
            tag: $tag > 0 ? $tag : null,
            wilaya: trim(self::string($request, 'wilaya')),
            source: in_array($source, ClientSource::values(), true) ? $source : '',
            missing: in_array($missing, self::MISSING, true) ? $missing : '',
        );
    }

    /** A query-string value as text; ?q[]=x must not become a 500. */
    private static function string(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }
}
