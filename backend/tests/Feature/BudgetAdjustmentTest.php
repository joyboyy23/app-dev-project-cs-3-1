<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetAdjustment;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_move_updates_both_sides_and_lists(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from, $to] = $this->seedPair();

        $this->actingAs($user);

        $res = $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 2000,
        ]);

        $res->assertCreated()
            ->assertJsonPath('amount_cents', 2000)
            ->assertJsonPath('from_category.id', $from->id)
            ->assertJsonPath('to_category.id', $to->id);

        $items = $this->spaJson('GET', '/api/v1/budgets?month=2026-03')->json('items');
        $fromRow = collect($items)->firstWhere('category.id', $from->id);
        $toRow = collect($items)->firstWhere('category.id', $to->id);

        $this->assertSame(10000, $fromRow['limit_cents']);
        $this->assertSame(10000, $fromRow['base_limit_cents']);
        $this->assertSame(0, $fromRow['adjustment_in_cents']);
        $this->assertSame(2000, $fromRow['adjustment_out_cents']);
        $this->assertSame(8000, $fromRow['available_cents']);

        $this->assertSame(2000, $toRow['adjustment_in_cents']);
        $this->assertSame(0, $toRow['adjustment_out_cents']);
        $this->assertSame(12000, $toRow['available_cents']);

        $list = $this->spaJson('GET', '/api/v1/budgets/adjustments?month=2026-03');
        $list->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_moving_more_than_source_remaining_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from, $to] = $this->seedPair();
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $from->id,
            'type' => 'expense',
            'amount_cents' => 7000,
            'occurred_on' => '2026-03-10',
        ]);

        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 3001,
        ])->assertStatus(422)
            ->assertJsonPath('error.fields.amount_cents', fn ($m) => is_string($m) && str_contains($m, 'remaining'));
    }

    public function test_same_category_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from] = $this->seedPair();
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $from->id,
            'amount_cents' => 1000,
        ])->assertStatus(422);
    }

    public function test_income_category_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from, $to] = $this->seedPair();
        $income = Category::factory()->income()->create(['user_id' => $user->id]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $income->id,
            'month' => '2026-03-01',
            'limit_cents' => 5000,
        ]);

        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $income->id,
            'amount_cents' => 1000,
        ])->assertStatus(422);
    }

    public function test_category_without_budget_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from] = $this->seedPair();
        $noBudget = Category::factory()->expense()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $noBudget->id,
            'amount_cents' => 1000,
        ])->assertStatus(422);
    }

    public function test_past_month_locked(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from, $to] = $this->seedPair(month: '2026-02');

        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-02',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 1000,
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'month_locked');
    }

    public function test_undo_restores_both_sides(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from, $to] = $this->seedPair();
        $this->actingAs($user);

        $created = $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 2500,
        ])->assertCreated()->json();

        $this->spaJson('DELETE', '/api/v1/budgets/adjustments/'.$created['id'])
            ->assertOk();

        $items = $this->spaJson('GET', '/api/v1/budgets?month=2026-03')->json('items');
        $fromRow = collect($items)->firstWhere('category.id', $from->id);
        $toRow = collect($items)->firstWhere('category.id', $to->id);

        $this->assertSame(0, $fromRow['adjustment_out_cents']);
        $this->assertSame(10000, $fromRow['available_cents']);
        $this->assertSame(0, $toRow['adjustment_in_cents']);
        $this->assertSame(10000, $toRow['available_cents']);
        $this->assertSoftDeleted('budget_adjustments', ['id' => $created['id']]);
    }

    public function test_ownership_returns_404(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from, $to] = $this->seedPair();
        $other = User::factory()->create();
        $this->actingAs($other);

        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 1000,
        ])->assertNotFound();

        $adj = BudgetAdjustment::factory()->create([
            'user_id' => $user->id,
            'month' => '2026-03-01',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 500,
        ]);

        $this->spaJson('DELETE', '/api/v1/budgets/adjustments/'.$adj->id)
            ->assertNotFound();
    }

    public function test_max_hit_at_99_100_101_and_status_unchanged(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-03-01',
            'limit_cents' => 10000,
            'rollover' => false,
        ]);
        $this->actingAs($user);

        foreach ([
            [9900, false, 'warning', 99],
            [10000, true, 'warning', 100],
            [10100, true, 'over', 101],
        ] as [$spent, $maxHit, $status, $percent]) {
            Transaction::query()->where('user_id', $user->id)->forceDelete();
            Transaction::factory()->create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'type' => 'expense',
                'amount_cents' => $spent,
                'occurred_on' => '2026-03-10',
            ]);

            $row = collect($this->spaJson('GET', '/api/v1/budgets?month=2026-03')->json('items'))
                ->firstWhere('category.id', $category->id);

            $this->assertSame($percent, $row['percent'], "percent for {$spent}");
            $this->assertSame($status, $row['status'], "status for {$spent}");
            $this->assertSame($maxHit, $row['max_hit'], "max_hit for {$spent}");
            $this->assertSame(max(0, $spent - 10000), $row['overage_cents']);
        }
    }

    public function test_budget_alert_includes_max_hit_and_overage(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'month' => '2026-03-01',
            'limit_cents' => 10000,
        ]);
        $this->actingAs($user);

        $res = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 10000,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
        ]);

        $res->assertCreated()
            ->assertJsonPath('budget_alert.max_hit', true)
            ->assertJsonPath('budget_alert.overage_cents', 0)
            ->assertJsonPath('budget_alert.status', 'warning');
    }

    public function test_concurrency_safe_amount_check(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15', 'Asia/Manila'));
        [$user, $from, $to] = $this->seedPair();
        $this->actingAs($user);

        // First adjustment consumes remaining capacity partially.
        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 8000,
        ])->assertCreated();

        // Second attempt that would overspend source must fail (locked read sees first).
        $this->spaJson('POST', '/api/v1/budgets/adjustments', [
            'month' => '2026-03',
            'from_category_id' => $from->id,
            'to_category_id' => $to->id,
            'amount_cents' => 3000,
        ])->assertStatus(422);

        $this->assertSame(1, BudgetAdjustment::query()->count());
        $this->assertDatabaseCount('budget_adjustments', 1);
    }

    /**
     * @return array{0: User, 1: Category, 2: Category}
     */
    private function seedPair(string $month = '2026-03'): array
    {
        $user = User::factory()->create();
        $from = Category::factory()->expense()->create(['user_id' => $user->id, 'name' => 'Transport']);
        $to = Category::factory()->expense()->create(['user_id' => $user->id, 'name' => 'Shopping']);

        foreach ([$from, $to] as $cat) {
            Budget::factory()->create([
                'user_id' => $user->id,
                'category_id' => $cat->id,
                'month' => $month.'-01',
                'limit_cents' => 10000,
                'rollover' => false,
            ]);
        }

        return [$user, $from, $to];
    }
}
