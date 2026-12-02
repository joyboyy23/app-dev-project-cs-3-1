<?php

namespace Tests\Unit;

use App\Models\Budget;
use App\Models\BudgetAdjustment;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetCalculatorAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_rollover_chain_uses_adjusted_limits(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        $donor = Category::factory()->expense()->create(['user_id' => $user->id]);

        foreach (['2026-01', '2026-02'] as $month) {
            Budget::factory()->create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'month' => $month.'-01',
                'limit_cents' => 10000,
                'rollover' => true,
            ]);
            Budget::factory()->create([
                'user_id' => $user->id,
                'category_id' => $donor->id,
                'month' => $month.'-01',
                'limit_cents' => 10000,
                'rollover' => false,
            ]);
        }

        // Move 3000 into category in January → effective Jan limit 13000
        BudgetAdjustment::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-01-01',
            'from_category_id' => $donor->id,
            'to_category_id' => $category->id,
            'amount_cents' => 3000,
        ]);

        // Spend 4000 in Jan → remaining = 13000 - 4000 = 9000 carry to Feb
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 4000,
            'occurred_on' => '2026-01-10',
        ]);

        $feb = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-02');

        $this->assertSame(10000, $feb['limit_cents']);
        $this->assertSame(10000, $feb['base_limit_cents']);
        $this->assertSame(9000, $feb['carry_in_cents']);
        $this->assertSame(19000, $feb['available_cents']);
    }

    public function test_adjustment_out_reduces_available_and_carry(): void
    {
        $user = User::factory()->create();
        $from = Category::factory()->expense()->create(['user_id' => $user->id]);
        $to = Category::factory()->expense()->create(['user_id' => $user->id]);

        foreach ([$from, $to] as $cat) {
            Budget::factory()->create([
                'user_id' => $user->id,
                'category_id' => $cat->id,
                'month' => '2026-01-01',
                'limit_cents' => 10000,
                'rollover' => true,
            ]);
            Budget::factory()->create([
                'user_id' => $user->id,
                'category_id' => $cat->id,
                'month' => '2026-02-01',
                'limit_cents' => 10000,
                'rollover' => true,
            ]);
        }

        BudgetAdjustment::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-01-01',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 2000,
        ]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $from->id,
            'type' => 'expense',
            'amount_cents' => 1000,
            'occurred_on' => '2026-01-05',
        ]);

        $jan = app(BudgetCalculator::class)->forCategoryMonth($user->id, $from->id, '2026-01');
        $this->assertSame(2000, $jan['adjustment_out_cents']);
        $this->assertSame(8000, $jan['available_cents']);
        $this->assertSame(7000, $jan['remaining_cents']);

        $feb = app(BudgetCalculator::class)->forCategoryMonth($user->id, $from->id, '2026-02');
        // carry = max(0, 8000 - 1000) = 7000
        $this->assertSame(7000, $feb['carry_in_cents']);
        $this->assertSame(17000, $feb['available_cents']);
    }
}
