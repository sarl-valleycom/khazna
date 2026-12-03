<?php

namespace App\Models;

use App\Enums\Cycle;
use App\Enums\ServiceKind;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A catalog entry: one product of a kind ("Google Workspace" is an email product). Its
 * defaults prefill new services and their billing; changing them never touches existing ones.
 *
 * @property int $id
 * @property ServiceKind $kind
 * @property string $name
 * @property string|null $description
 * @property Cycle|null $default_cycle
 * @property int|null $default_unit_amount_cents
 * @property string|null $unit_label
 * @property int|null $default_supplier_id
 * @property int|null $warranty_months
 * @property bool $active
 * @property int $position
 */
#[Fillable([
    'kind',
    'name',
    'description',
    'default_cycle',
    'default_unit_amount_cents',
    'unit_label',
    'default_supplier_id',
    'warranty_months',
    'active',
    'position',
])]
class ServiceType extends Model
{
    use Auditable;

    /** The type services brought over from old contracts start under, until they are classified. */
    public const LEGACY_NAME = 'Legacy subscription';

    protected function casts(): array
    {
        return [
            'kind' => ServiceKind::class,
            'default_cycle' => Cycle::class,
            'default_unit_amount_cents' => 'integer',
            'default_supplier_id' => 'integer',
            'warranty_months' => 'integer',
            'active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'default_supplier_id');
    }

    /** @param  Builder<ServiceType>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name');
    }

    public static function legacy(): self
    {
        return self::query()->where('kind', ServiceKind::Other->value)->where('name', self::LEGACY_NAME)->firstOrFail();
    }
}
