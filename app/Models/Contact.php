<?php

namespace App\Models;

use App\Enums\Language;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person at a client. When someone leaves the company their row stays, with `left_on`.
 *
 * @property int $id
 * @property int $client_id
 * @property string $name
 * @property string|null $job_title
 * @property bool $is_primary
 * @property bool $is_billing
 * @property bool $is_technical
 * @property bool $is_decision_maker
 * @property string|null $phone
 * @property bool $phone_is_whatsapp
 * @property string|null $email
 * @property Language|null $preferred_language
 * @property string|null $notes
 * @property CarbonImmutable|null $left_on
 */
#[Fillable([
    'client_id', 'name', 'job_title', 'is_primary', 'is_billing', 'is_technical',
    'is_decision_maker', 'phone', 'phone_is_whatsapp', 'email', 'preferred_language', 'notes', 'left_on',
])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'is_primary' => 'boolean',
            'is_billing' => 'boolean',
            'is_technical' => 'boolean',
            'is_decision_maker' => 'boolean',
            'phone_is_whatsapp' => 'boolean',
            'preferred_language' => Language::class,
            'left_on' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * People still at the client.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('left_on'));
    }

    public function hasLeft(): bool
    {
        return $this->left_on !== null;
    }
}
