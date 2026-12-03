<?php

namespace App\Models;

use App\Enums\NoteKind;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $client_id
 * @property int|null $service_id
 * @property NoteKind $kind
 * @property string $body
 * @property bool $pinned
 * @property int|null $author_id
 * @property CarbonImmutable|null $edited_at
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['client_id', 'service_id', 'kind', 'body', 'pinned', 'author_id', 'edited_at'])]
class Note extends Model
{
    use Auditable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'service_id' => 'integer',
            'kind' => NoteKind::class,
            'pinned' => 'boolean',
            'author_id' => 'integer',
            'edited_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
