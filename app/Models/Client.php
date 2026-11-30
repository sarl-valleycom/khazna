<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * A client is shared by every office and every user, like its contracts and
 * dues. Only money accounts belong to an office.
 *
 * @property int $id
 * @property string $name
 * @property string|null $contact
 * @property string $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $notes
 * @property string|null $crm_lead_id
 */
#[Fillable([
    'name',
    'contact',
    'phone',
    'email',
    'address',
    'notes',
    'crm_lead_id',
])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use Auditable, HasFactory, SoftDeletes;

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /** @return HasMany<Due, $this> */
    public function dues(): HasMany
    {
        return $this->hasMany(Due::class);
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException(__('Clients are soft-deleted and cannot be permanently deleted.'));
    }
}
