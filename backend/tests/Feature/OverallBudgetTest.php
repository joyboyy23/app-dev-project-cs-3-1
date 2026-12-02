<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetDeferral;
use App\Models\Category;
use App\Models\OverallBudget;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OverallBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_lookup_fallback_and_status_thresholds(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-01-01',
            'limit_cents' => 10000,
        ]);
        $this->actingAs($user);

        // February falls back to January
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 7900,
            'occurred_on' => '2026-02-10',
        ]);
        $feb = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-02')->assertOk();
        $this->assertSame(10000, $feb->json('base_limit_cents'));
        $this->assertSame(10000, $feb->json('available_cents'));
        $this->assertSame(79, $feb->json('percent'));
        $this->assertSame('ok', $feb->json('status'));
        $this->assertFalse($feb->json('max_hit'));

        Transaction::query()->where('user_id', $user->id)->forceDelete();
        foreach ([
            [8000, 'warning', 80, false],
            [9900, 'warning', 99, false],
            [10000, 'reached', 100, true],
            [10100, 'over', 101, true],
        ] as [$spent, $status, $percent, $maxHit]) {
            Transaction::factory()->create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'type' => 'expense',
                'amount_cents' => $spent,
                'occurred_on' => '2026-02-10',
            ]);
            $row = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-02')->json();
            $this->assertSame($percent, $row['percent'], "percent {$spent}");
            $this->assertSame($status, $row['status'], "status {$spent}");
            $this->assertSame($maxHit, $row['max_hit'], "max_hit {$spent}");
            Transaction::query()->where('user_id', $user->id)->forceDelete();
        }
    }

    public function test_available_zero_or_negative_no_divide_by_zero(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-03-01',
            'limit_cents' => 0,
        ]);
        $this->actingAs($user);

        $zero = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-03')->json();
        $this->assertSame(100, $zero['percent']);
        $this->assertSame('reached', $zero['status']);
        $this->assertTrue($zero['max_hit']);

        OverallBudget::query()->where('user_id', $user->id)->delete();
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-02-01',
            'limit_cents' => 5000,
        ]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-03-01',
            'limit_cents' => 5000,
        ]);
        BudgetDeferral::factory()->create([
            'user_id' => $user->id,
            'from_month' => '2026-02-01',
            'to_month' => '2026-03-01',
            'amount_cents' => 8000,
        ]);

        $neg = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-03')->json();
        $this->assertSame(-3000, $neg['available_cents']);
        $this->assertSame(100, $neg['percent']);
        $this->assertTrue($neg['max_hit']);
        $this->assertIsInt($neg['available_cents']);
    }

    public function test_defer_default_partial_too_much_and_without_limit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-03-01',
            'limit_cents' => 10000,
        ]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-04-01',
            'limit_cents' => 10000,
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 13000,
            'occurred_on' => '2026-03-10',
        ]);
        $this->actingAs($user);

        // Partial
        $this->spaJson('POST', '/api/v1/budgets/overall/defer?month=2026-03', [
            'amount_cents' => 1000,
        ])->assertCreated()->assertJsonPath('amount_cents', 1000);

        // Default = remaining deferrable (2000)
        $def = $this->spaJson('POST', '/api/v1/budgets/overall/defer?month=2026-03', []);
        $def->assertCreated()->assertJsonPath('amount_cents', 2000);

        $april = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-04')->json();
        $this->assertSame(3000, $april['deferred_in_cents']);
        $this->assertSame(7000, $april['available_cents']);

        // Too much
        $this->spaJson('POST', '/api/v1/budgets/overall/defer?month=2026-03', [
            'amount_cents' => 1,
        ])->assertStatus(422);

        // Without limit
        $other = User::factory()->create();
        $this->actingAs($other);
        $this->spaJson('POST', '/api/v1/budgets/overall/defer?month=2026-03', [])
            ->assertStatus(422);
    }

    public function test_defer_non_current_month_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-02-01',
            'limit_cents' => 10000,
        ]);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/budgets/overall/defer?month=2026-02', [
            'amount_cents' => 100,
        ])->assertStatus(422)->assertJsonPath('error.code', 'month_locked');
    }

    public function test_undo_deferral_and_overage_shrinking_keeps_deferral(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-03-01',
            'limit_cents' => 10000,
        ]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-04-01',
            'limit_cents' => 10000,
        ]);
        $tx = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 15000,
            'occurred_on' => '2026-03-10',
        ]);
        $this->actingAs($user);

        $created = $this->spaJson('POST', '/api/v1/budgets/overall/defer?month=2026-03', [])
            ->assertCreated()
            ->json();

        $this->assertSame(5000, $created['amount_cents']);

        // Shrink overage by deleting the expense — deferral remains
        $this->spaJson('DELETE', '/api/v1/transactions/'.$tx->id)->assertOk();
        $overall = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-03')->json();
        $this->assertSame(0, $overall['overage_cents']);
        $this->assertSame(5000, $overall['deferred_out_cents']);
        $this->assertCount(1, $overall['deferrals_out']);
        $this->assertSame(0, $overall['deferrable_cents']);

        $this->spaJson('DELETE', '/api/v1/budgets/overall/deferrals/'.$created['id'])
            ->assertOk();
        $this->assertSoftDeleted('budget_deferrals', ['id' => $created['id']]);

        $april = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-04')->json();
        $this->assertSame(0, $april['deferred_in_cents']);
        $this->assertSame(10000, $april['available_cents']);
    }

    public function test_deleted_transactions_excluded_and_month_boundaries(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-03-01',
            'limit_cents' => 10000,
        ]);
        $this->actingAs($user);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 2000,
            'occurred_on' => '2026-03-01',
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 3000,
            'occurred_on' => '2026-03-31',
        ]);
        $deleted = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 4000,
            'occurred_on' => '2026-03-15',
        ]);
        $deleted->delete();

        // Outside month
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 9000,
            'occurred_on' => '2026-02-28',
        ]);

        $row = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-03')->json();
        $this->assertSame(5000, $row['spent_cents']);
        $this->assertIsInt($row['spent_cents']);
    }

    public function test_upsert_delete_summary_dashboard_and_ownership(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-03-01',
            'limit_cents' => 3000,
        ]);
        $this->actingAs($user);

        $this->spaJson('PUT', '/api/v1/budgets/overall?month=2026-03', [
            'limit_cents' => 10000,
        ])->assertOk()->assertJsonPath('limit_cents', 10000);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 10000,
            'occurred_on' => '2026-03-10',
        ]);

        $summary = $this->spaJson('GET', '/api/v1/budgets/summary?month=2026-03')->json();
        $this->assertTrue($summary['overall_max_hit']);
        $this->assertContains($category->id, $summary['category_ids_max_hit']);
        $this->assertGreaterThanOrEqual(2, $summary['attention_count']);

        $dash = $this->spaJson('GET', '/api/v1/dashboard?month=2026-03')->json();
        $this->assertNotNull($dash['overall_budget']);
        $this->assertTrue($dash['overall_budget']['max_hit']);

        $this->spaJson('DELETE', '/api/v1/budgets/overall?month=2026-03')->assertOk();
        $this->assertNull(
            $this->spaJson('GET', '/api/v1/dashboard?month=2026-03')->json('overall_budget')
        );

        $other = User::factory()->create();
        $deferral = BudgetDeferral::factory()->create([
            'user_id' => $user->id,
            'from_month' => '2026-03-01',
            'to_month' => '2026-04-01',
            'amount_cents' => 100,
        ]);
        $this->actingAs($other);
        $this->spaJson('DELETE', '/api/v1/budgets/overall/deferrals/'.$deferral->id)
            ->assertNotFound();
    }

    public function test_can_defer_fields_and_preview(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-03-01',
            'limit_cents' => 10000,
        ]);
        OverallBudget::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-04-01',
            'limit_cents' => 8000,
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount_cents' => 12000,
            'occurred_on' => '2026-03-05',
        ]);
        $this->actingAs($user);

        $row = $this->spaJson('GET', '/api/v1/budgets/overall?month=2026-03')->json();
        $this->assertTrue($row['can_defer']);
        $this->assertSame(2000, $row['deferrable_cents']);
        $this->assertSame(6000, $row['next_month_available_preview_cents']);
        $this->assertSame(0, $row['category_limits_total_cents']); // no category budgets
    }
}
