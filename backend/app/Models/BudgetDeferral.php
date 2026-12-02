<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Support\HasUuids;
use Database\Factories\BudgetDeferralFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['user_id', 'from_month', 'to_month', 'amount_cents'])]
class BudgetDeferral extends Model
{
    /** @use HasFactory<BudgetDeferralFactory> */
    use BelongsToUser, HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_month' => 'date',
            'to_month' => 'date',
            'amount_cents' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
