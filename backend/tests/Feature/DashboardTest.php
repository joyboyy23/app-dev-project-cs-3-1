<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_totals_net_percent_others_and_is_empty(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $empty = $this->spaJson('GET', '/api/v1/dashboard?month=2026-03');
        $empty->assertOk()
            ->assertJsonPath('is_empty', true)
            ->assertJsonPath('spent_percent_of_income', 0);

        $cats = collect(range(1, 4))->map(fn ($i) => Category::factory()->expense()->create([
            'user_id' => $user->id,
            'name' => "Cat{$i}",
            'color' => '#111111',
        ]));
        $incomeCat = Category::factory()->income()->create(['user_id' => $user->id]);

        // expenses: 4000, 3000, 2000, 1000 = 10000
        foreach ($cats->values() as $i => $cat) {
            Transaction::factory()->create([
                'user_id' => $user->id,
                'category_id' => $cat->id,
                'type' => 'expense',
                'amount_cents' => (4 - $i) * 1000,
                'occurred_on' => '2026-03-10',
            ]);
        }

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $incomeCat->id,
            'type' => 'income',
            'amount_cents' => 20000,
            'occurred_on' => '2026-03-01',
        ]);

        $deleted = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $cats[0]->id,
            'type' => 'expense',
            'amount_cents' => 9999,
            'occurred_on' => '2026-03-05',
        ]);
        $deleted->delete();

        $response = $this->spaJson('GET', '/api/v1/dashboard?month=2026-03');
        $response->assertOk()
            ->assertJsonPath('income_cents', 20000)
            ->assertJsonPath('expenses_cents', 10000)
            ->assertJsonPath('net_cents', 10000)
            ->assertJsonPath('spent_percent_of_income', 50)
            ->assertJsonPath('is_empty', false);

        $top = $response->json('top_categories');
        $this->assertCount(4, $top);
        $others = collect($top)->firstWhere('name', 'Others');
        $this->assertNotNull($others);
        $this->assertNull($others['id']);
        $this->assertSame(1000, $others['amount_cents']);
        $topSum = collect($top)->take(3)->sum('amount_cents');
        $this->assertSame(10000 - $topSum, $others['amount_cents']);
    }

    public function test_zero_income_gives_zero_percent(): void
    {
        $user = User::factory()->create();
        $cat = Category::factory()->expense()->create(['user_id' => $user->id]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $cat->id,
            'type' => 'expense',
            'amount_cents' => 500,
            'occurred_on' => '2026-03-01',
        ]);
        $this->actingAs($user);

        $this->spaJson('GET', '/api/v1/dashboard?month=2026-03')
            ->assertOk()
            ->assertJsonPath('income_cents', 0)
            ->assertJsonPath('spent_percent_of_income', 0);
    }
}
