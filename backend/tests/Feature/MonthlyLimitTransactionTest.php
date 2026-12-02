<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OverallBudget;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyLimitTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_under_limit_no_409(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 5000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
        ])->assertCreated()
            ->assertJsonMissingPath('error');
    }

    public function test_create_crossing_max_returns_409_with_details(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-04-01',
            'limit_cents' => 10000,
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9000,
            'occurred_on' => '2026-03-05',
        ]);
        $this->actingAs($user);

        $res = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 2000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
        ]);

        $res->assertStatus(409)
            ->assertJsonPath('error.code', 'monthly_limit_reached')
            ->assertJsonPath('error.details.spent_before_cents', 9000)
            ->assertJsonPath('error.details.spent_after_cents', 11000)
            ->assertJsonPath('error.details.overage_after_cents', 1000)
            ->assertJsonPath('error.details.can_defer', true);

        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_acknowledge_limit_creates_with_overall_alert(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9000,
            'occurred_on' => '2026-03-05',
        ]);
        $this->actingAs($user);

        $res = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 2000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
            'acknowledge_limit' => true,
        ]);

        $res->assertCreated()
            ->assertJsonPath('overall_alert.max_hit', true)
            ->assertJsonPath('overall_alert.deferred_created', false);
    }

    public function test_defer_overage_creates_deferral_atomically(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-04-01',
            'limit_cents' => 10000,
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9000,
            'occurred_on' => '2026-03-05',
        ]);
        $this->actingAs($user);

        $res = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 2000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
            'defer_overage' => true,
        ]);

        $res->assertCreated()
            ->assertJsonPath('overall_alert.deferred_created', true)
            ->assertJsonPath('overall_alert.deferred_amount_cents', 1000);

        $this->assertDatabaseCount('budget_deferrals', 1);
        $april = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-04')->json();
        $this->assertSame(1000, $april['deferred_in_cents']);
        $this->assertSame(9000, $april['available_cents']);
    }

    public function test_defer_in_past_month_rejected_and_rolls_back(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000, '2026-02');
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9000,
            'occurred_on' => '2026-02-05',
        ]);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 2000,
            'category_id' => $category->id,
            'occurred_on' => '2026-02-10',
            'defer_overage' => true,
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'deferral_not_allowed');

        $this->assertSame(1, Transaction::query()->where('user_id', $user->id)->count());
        $this->assertDatabaseCount('budget_deferrals', 0);
    }

    public function test_edit_increase_blocked_decrease_allowed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        $tx = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9500,
            'occurred_on' => '2026-03-10',
        ]);
        $this->actingAs($user);

        $this->spaJson('PATCH', "/api/v1/transactions/{$tx->id}", [
            'amount_cents' => 11000,
        ])->assertStatus(409);

        $this->spaJson('PATCH', "/api/v1/transactions/{$tx->id}", [
            'amount_cents' => 8000,
        ])->assertOk()->assertJsonPath('amount_cents', 8000);
    }

    public function test_income_never_blocked(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user] = $this->seedLimit(10000);
        $income = Category::factory()->income()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'income',
            'amount_cents' => 999999,
            'category_id' => $income->id,
            'occurred_on' => '2026-03-10',
        ])->assertCreated();
    }

    public function test_duplicate_guard_then_limit_check(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9000,
            'occurred_on' => '2026-03-10',
            'created_at' => now(),
        ]);
        $this->actingAs($user);

        // Same amount/category/date within 60s → duplicate first
        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 9000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
        ])->assertStatus(409)
            ->assertJsonPath('error.code', 'possible_duplicate');

        // With allow_duplicate, limit check fires
        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 9000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
            'allow_duplicate' => true,
        ])->assertStatus(409)
            ->assertJsonPath('error.code', 'monthly_limit_reached');

        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 9000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
            'allow_duplicate' => true,
            'acknowledge_limit' => true,
        ])->assertCreated();
    }

    public function test_idempotent_replay_does_not_store_409(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9500,
            'occurred_on' => '2026-03-05',
        ]);
        $this->actingAs($user);

        $headers = ['Idempotency-Key' => 'limit-key-1'];
        $body = [
            'type' => 'expense',
            'amount_cents' => 1000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
        ];

        $this->spaJson('POST', '/api/v1/transactions', $body, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('idempotency_keys', 0);

        $ok = array_merge($body, ['acknowledge_limit' => true]);
        $this->spaJson('POST', '/api/v1/transactions', $ok, $headers)
            ->assertCreated();

        $this->spaJson('POST', '/api/v1/transactions', $ok, $headers)
            ->assertCreated();

        $this->assertSame(2, Transaction::query()->where('user_id', $user->id)->count());
    }

    public function test_ownership_404(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $category] = $this->seedLimit(10000);
        $tx = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 1000,
            'occurred_on' => '2026-03-10',
        ]);
        $other = User::factory()->create();
        $this->actingAs($other);

        $this->spaJson('PATCH', "/api/v1/transactions/{$tx->id}", [
            'amount_cents' => 2000,
            'acknowledge_limit' => true,
        ])->assertNotFound();
    }

    /**
     * @return array{0: User, 1: Category}
     */
    private function seedLimit(int $limit, string $month = '2026-03'): array
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => $month.'-01',
            'limit_cents' => $limit,
        ]);

        return [$user, $category];
    }
}
