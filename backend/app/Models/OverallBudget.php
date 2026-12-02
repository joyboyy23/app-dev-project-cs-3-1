<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Support\HasUuids;
use Database\Factories\OverallBudgetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'month', 'limit_cents'])]
class OverallBudget extends Model
{
    /** @use HasFactory<OverallBudgetFactory> */
    use BelongsToUser, HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'date',
            'limit_cents' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
