<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $color
 */
#[Fillable(['name', 'color'])]
class Tag extends Model
{
    public const COLORS = ['slate', 'red', 'amber', 'green', 'blue', 'violet', 'pink'];

    /** @return MorphToMany<Client, $this> */
    public function clients(): MorphToMany
    {
        return $this->morphedByMany(Client::class, 'taggable');
    }
}
