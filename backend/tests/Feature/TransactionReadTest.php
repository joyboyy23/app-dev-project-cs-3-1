<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_boundaries_filters_search_pagination_and_day_totals(): void
    {
        $user = User::factory()->create();
        $food = Category::factory()->expense()->create([
            'user_id' => $user->id,
            'name' => 'Food',
        ]);
        $salary = Category::factory()->income()->create([
            'user_id' => $user->id,
            'name' => 'Salary',
        ]);
        $this->actingAs($user);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $food->id,
            'type' => 'expense',
            'amount_cents' => 1000,
            'occurred_on' => '2026-03-01',
            'note' => 'March first',
            'created_at' => '2026-03-01 10:00:00',
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $salary->id,
            'type' => 'income',
            'amount_cents' => 5000,
            'occurred_on' => '2026-03-31',
            'note' => 'March last',
            'created_at' => '2026-03-31 10:00:00',
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $food->id,
            'type' => 'expense',
            'amount_cents' => 200,
            'occurred_on' => '2026-04-01',
            'note' => 'April',
        ]);

        $deleted = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $food->id,
            'type' => 'expense',
            'amount_cents' => 50,
            'occurred_on' => '2026-03-15',
            'note' => 'gone',
        ]);
        $deleted->delete();

        $month = $this->spaJson('GET', '/api/v1/transactions?month=2026-03');
        $month->assertOk();
        $ids = collect($month->json('items'))->pluck('id');
        $this->assertCount(2, $ids);
        $this->assertFalse($ids->contains($deleted->id));

        $this->assertSame( -1000, $month->json('day_totals')['2026-03-01']);
        $this->assertSame(5000, $month->json('day_totals')['2026-03-31']);

        $search = $this->spaJson('GET', '/api/v1/transactions?q=food');
        $search->assertOk();
        $this->assertTrue(collect($search->json('items'))->every(
            fn ($item) => str_contains(strtolower($item['category']['name'].($item['note'] ?? '')), 'food')
                || str_contains(strtolower($item['note'] ?? ''), 'food')
                || $item['category']['name'] === 'Food'
        ));

        $filtered = $this->spaJson('GET', '/api/v1/transactions?type=expense&category_id='.$food->id.'&month=2026-03');
        $filtered->assertOk();
        $this->assertCount(1, $filtered->json('items'));

        // pagination without gaps/duplicates
        Transaction::factory()->count(5)->create([
            'user_id' => $user->id,
            'category_id' => $food->id,
            'type' => 'expense',
            'occurred_on' => '2026-03-10',
        ]);

        $page1 = $this->spaJson('GET', '/api/v1/transactions?month=2026-03&limit=3');
        $page1->assertOk();
        $this->assertCount(3, $page1->json('items'));
        $this->assertNotNull($page1->json('next_cursor'));

        $page2 = $this->spaJson('GET', '/api/v1/transactions?month=2026-03&limit=3&cursor='.$page1->json('next_cursor'));
        $page2->assertOk();

        $allIds = collect($page1->json('items'))->pluck('id')
            ->merge(collect($page2->json('items'))->pluck('id'));
        $this->assertSame($allIds->count(), $allIds->unique()->count());
    }
}
