<?php

namespace Database\Factories;

use App\Models\BudgetAdjustment;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetAdjustment>
 */
class BudgetAdjustmentFactory extends Factory
{
    protected $model = BudgetAdjustment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'month' => now('Asia/Manila')->startOfMonth()->toDateString(),
            'from_category_id' => Category::factory()->expense(),
            'to_category_id' => Category::factory()->expense(),
            'amount_cents' => 1000,
        ];
    }
}
