<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $occurredOn = $this->occurred_on instanceof Carbon
            ? $this->occurred_on->toDateString()
            : (string) $this->occurred_on;

        $today = now('Asia/Manila')->toDateString();
        $amount = (int) $this->amount_cents;

        $payload = [
            'id' => $this->id,
            'type' => $this->type,
            'amount_cents' => $amount,
            'category_id' => $this->category_id,
            'occurred_on' => $occurredOn,
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];

        if ($this->relationLoaded('category') && $this->category) {
            $payload['category'] = [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'color' => $this->category->color,
                'icon' => $this->category->icon,
            ];
        }

        if ($amount > 100_000_000) {
            $payload['large_amount'] = true;
        }

        if ($occurredOn > $today) {
            $payload['upcoming'] = true;
        }

        if (isset($this->additional['budget_alert'])) {
            $payload['budget_alert'] = $this->additional['budget_alert'];
        }

        return $payload;
    }
}
