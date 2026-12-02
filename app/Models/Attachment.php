<?php

namespace App\Models;

use App\Enums\AttachmentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A file of any record, stored on the private disk under a random name and only ever
 * served through AttachmentController, which checks the policy first.
 *
 * @property int $id
 * @property int|null $client_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property AttachmentKind $kind
 * @property string $original_name
 * @property string $path
 * @property string $mime
 * @property int $size_bytes
 * @property int|null $uploaded_by
 */
#[Fillable(['client_id', 'attachable_type', 'attachable_id', 'kind', 'original_name', 'path', 'mime', 'size_bytes', 'uploaded_by'])]
class Attachment extends Model
{
    use SoftDeletes;

    public const DISK = 'local';

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'attachable_id' => 'integer',
            'kind' => AttachmentKind::class,
            'size_bytes' => 'integer',
            'uploaded_by' => 'integer',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
