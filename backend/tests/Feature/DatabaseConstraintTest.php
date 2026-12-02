<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_transactions_reject_zero_amount_cents(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);

        $this->expectException(QueryException::class);

        Transaction::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 0,
            'occurred_on' => now()->toDateString(),
            'note' => null,
        ]);
    }

    public function test_budgets_reject_month_not_on_first_day(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);

        $this->expectException(QueryException::class);

        Budget::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-03-15',
            'limit_cents' => 10_000,
            'rollover' => false,
        ]);
    }
}
