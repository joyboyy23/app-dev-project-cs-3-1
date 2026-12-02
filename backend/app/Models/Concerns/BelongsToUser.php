<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToUser
{
    #[Scope]
    protected function forUser(Builder $query, User|string $user): void
    {
        $query->where($this->getTable().'.user_id', $user instanceof User ? $user->id : $user);
    }
}
