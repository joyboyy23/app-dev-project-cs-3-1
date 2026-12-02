<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Concerns\HasUuids as EloquentHasUuids;

/**
 * UUID primary keys (uuid7) for domain models.
 */
trait HasUuids
{
    use EloquentHasUuids;
}
