<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_upsert_delete_fallback_and_status_thresholds(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $this->spaJson('PUT', "/api/v1/budgets/{$category->id}?month=2026-01", [
            'limit_cents' => 10000,
            'rollover' => false,
        ])->assertOk()
            ->assertJsonPath('limit_cents', 10000);

        // Fallback: February has no row, uses January's limit
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 7900,
            'occurred_on' => '2026-02-10',
        ]);

        $feb = $this->spaJson('GET', '/api/v1/budgets?month=2026-02');
        $feb->assertOk();
        $row = collect($feb->json('items'))->firstWhere('category.id', $category->id);
        $this->assertSame(10000, $row['limit_cents']);
        $this->assertSame(0, $row['carry_in_cents']);
        $this->assertSame(79, $row['percent']);
        $this->assertSame('ok', $row['status']);

        // Edit only February — January untouched
        $this->spaJson('PUT', "/api/v1/budgets/{$category->id}?month=2026-02", [
            'limit_cents' => 10000,
            'rollover' => false,
        ])->assertOk();

        $this->assertDatabaseHas('budgets', [
            'category_id' => $category->id,
            'month' => '2026-01-01',
            'limit_cents' => 10000,
            'rollover' => false,
        ]);

        // 80% = warning
        Transaction::query()->where('user_id', $user->id)->forceDelete();
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 8000,
            'occurred_on' => '2026-02-10',
        ]);
        $row80 = collect($this->spaJson('GET', '/api/v1/budgets?month=2026-02')->json('items'))
            ->firstWhere('category.id', $category->id);
        $this->assertSame(80, $row80['percent']);
        $this->assertSame('warning', $row80['status']);

        // 100% = warning
        Transaction::query()->where('user_id', $user->id)->forceDelete();
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 10000,
            'occurred_on' => '2026-02-10',
        ]);
        $row100 = collect($this->spaJson('GET', '/api/v1/budgets?month=2026-02')->json('items'))
            ->firstWhere('category.id', $category->id);
        $this->assertSame(100, $row100['percent']);
        $this->assertSame('warning', $row100['status']);

        // 101% = over
        Transaction::query()->where('user_id', $user->id)->forceDelete();
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 10100,
            'occurred_on' => '2026-02-10',
        ]);
        $row101 = collect($this->spaJson('GET', '/api/v1/budgets?month=2026-02')->json('items'))
            ->firstWhere('category.id', $category->id);
        $this->assertSame(101, $row101['percent']);
        $this->assertSame('over', $row101['status']);

        $this->spaJson('DELETE', "/api/v1/budgets/{$category->id}?month=2026-02")
            ->assertOk();
        $this->assertDatabaseMissing('budgets', [
            'category_id' => $category->id,
            'month' => '2026-02-01',
        ]);
    }

    public function test_income_category_rejected_and_ownership(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $income = Category::factory()->income()->create(['user_id' => $user->id]);
        $expense = Category::factory()->expense()->create(['user_id' => $other->id]);
        $this->actingAs($user);

        $this->spaJson('PUT', "/api/v1/budgets/{$income->id}?month=2026-03", [
            'limit_cents' => 1000,
        ])->assertUnprocessable();

        $this->spaJson('PUT', "/api/v1/budgets/{$expense->id}?month=2026-03", [
            'limit_cents' => 1000,
        ])->assertNotFound();
    }
}
