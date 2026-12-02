<?php

namespace Database\Factories;

use App\Models\BudgetDeferral;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetDeferral>
 */
class BudgetDeferralFactory extends Factory
{
    protected $model = BudgetDeferral::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $from = now('Asia/Manila')->startOfMonth();

        return [
            'user_id' => User::factory(),
            'from_month' => $from->toDateString(),
            'to_month' => $from->copy()->addMonth()->toDateString(),
            'amount_cents' => 1000,
        ];
    }
}
