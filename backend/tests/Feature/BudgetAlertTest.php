<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_budget_alert_at_warning_and_over_not_below(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create([
            'user_id' => $user->id,
            'name' => 'Food',
        ]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-03-01',
            'limit_cents' => 10000,
            'rollover' => false,
        ]);
        $this->actingAs($user);

        $below = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 7000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-05',
            'allow_duplicate' => true,
        ]);
        $below->assertCreated();
        $this->assertArrayNotHasKey('budget_alert', $below->json());

        Transaction::query()->where('user_id', $user->id)->forceDelete();

        $warn = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 8000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-05',
            'allow_duplicate' => true,
        ]);
        $warn->assertCreated()
            ->assertJsonPath('budget_alert.status', 'warning')
            ->assertJsonPath('budget_alert.percent', 80);

        Transaction::query()->where('user_id', $user->id)->forceDelete();

        $over = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 11000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-05',
            'allow_duplicate' => true,
        ]);
        $over->assertCreated()
            ->assertJsonPath('budget_alert.status', 'over');
    }
}
