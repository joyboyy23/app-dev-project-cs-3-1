<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Concerns\HasUuids as EloquentHasUuids;

/**
 * UUID primary keys (uuid7) for domain models.
 * Wire onto models in a later step — do not migrate users yet.
 */
trait HasUuids
{
    use EloquentHasUuids;
}
