<?php

namespace Tests\Unit;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_month_has_no_carry_in(): void
    {
        [$user, $category] = $this->seedUserCategory();
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-01-01',
            'limit_cents' => 10000,
            'rollover' => true,
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 3000,
            'occurred_on' => '2026-01-15',
        ]);

        $result = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-01');

        $this->assertSame(0, $result['carry_in_cents']);
        $this->assertSame(10000, $result['available_cents']);
        $this->assertSame(7000, $result['remaining_cents']);
    }

    public function test_three_month_rollover_chain(): void
    {
        [$user, $category] = $this->seedUserCategory();

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            Budget::factory()->create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'month' => $month.'-01',
                'limit_cents' => 10000,
                'rollover' => true,
            ]);
        }

        // Jan spend 4000 → remaining 6000 carry to Feb
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 4000,
            'occurred_on' => '2026-01-10',
        ]);
        // Feb spend 5000 → available 16000, remaining 11000 carry to Mar
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 5000,
            'occurred_on' => '2026-02-10',
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 2000,
            'occurred_on' => '2026-03-10',
        ]);

        $mar = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-03');

        $this->assertSame(11000, $mar['carry_in_cents']);
        $this->assertSame(21000, $mar['available_cents']);
        $this->assertSame(19000, $mar['remaining_cents']);
    }

    public function test_overspend_resets_carry_to_zero(): void
    {
        [$user, $category] = $this->seedUserCategory();

        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-01-01',
            'limit_cents' => 10000,
            'rollover' => true,
        ]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-02-01',
            'limit_cents' => 10000,
            'rollover' => true,
        ]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 15000,
            'occurred_on' => '2026-01-10',
        ]);

        $feb = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-02');

        $this->assertSame(0, $feb['carry_in_cents']);
        $this->assertSame(10000, $feb['available_cents']);
    }

    public function test_toggling_rollover_off_stops_carry(): void
    {
        [$user, $category] = $this->seedUserCategory();

        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-01-01',
            'limit_cents' => 10000,
            'rollover' => true,
        ]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-02-01',
            'limit_cents' => 10000,
            'rollover' => false,
        ]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 2000,
            'occurred_on' => '2026-01-10',
        ]);

        $feb = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-02');
        $this->assertSame(0, $feb['carry_in_cents']);
    }

    public function test_editing_old_spend_changes_later_carry_in(): void
    {
        [$user, $category] = $this->seedUserCategory();

        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-01-01',
            'limit_cents' => 10000,
            'rollover' => true,
        ]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-02-01',
            'limit_cents' => 10000,
            'rollover' => true,
        ]);

        $jan = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 2000,
            'occurred_on' => '2026-01-10',
        ]);

        $before = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-02');
        $this->assertSame(8000, $before['carry_in_cents']);

        $jan->update(['amount_cents' => 6000]);

        $after = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-02');
        $this->assertSame(4000, $after['carry_in_cents']);
    }

    public function test_fallback_row_rollover_applies(): void
    {
        [$user, $category] = $this->seedUserCategory();

        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-01-01',
            'limit_cents' => 10000,
            'rollover' => true,
        ]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 2500,
            'occurred_on' => '2026-01-10',
        ]);

        // No Feb row — fallback uses Jan limit+rollover
        $feb = app(BudgetCalculator::class)->forCategoryMonth($user->id, $category->id, '2026-02');

        $this->assertSame(10000, $feb['limit_cents']);
        $this->assertTrue($feb['rollover']);
        $this->assertSame(7500, $feb['carry_in_cents']);
        $this->assertSame(17500, $feb['available_cents']);
    }

    /**
     * @return array{0: User, 1: Category}
     */
    private function seedUserCategory(): array
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);

        return [$user, $category];
    }
}
