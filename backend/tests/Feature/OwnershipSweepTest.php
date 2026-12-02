<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnershipSweepTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_a_gets_404_on_user_b_resources(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $category = Category::factory()->expense()->create(['user_id' => $owner->id]);
        $transaction = Transaction::factory()->create([
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'type' => 'expense',
        ]);
        $transaction->delete();

        Budget::factory()->create([
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'month' => '2026-03-01',
            'limit_cents' => 5000,
        ]);

        $this->actingAs($intruder);

        $this->spaJson('PATCH', "/api/v1/categories/{$category->id}", ['name' => 'Nope'])
            ->assertNotFound();
        $this->spaJson('POST', "/api/v1/categories/{$category->id}/archive")
            ->assertNotFound();
        $this->spaJson('POST', "/api/v1/categories/{$category->id}/unarchive")
            ->assertNotFound();

        $this->spaJson('GET', "/api/v1/transactions/{$transaction->id}")
            ->assertNotFound();
        $this->spaJson('PATCH', "/api/v1/transactions/{$transaction->id}", ['note' => 'x'])
            ->assertNotFound();
        $this->spaJson('DELETE', "/api/v1/transactions/{$transaction->id}")
            ->assertNotFound();
        $this->spaJson('POST', "/api/v1/transactions/{$transaction->id}/restore")
            ->assertNotFound();

        $this->spaJson('PUT', "/api/v1/budgets/{$category->id}?month=2026-03", [
            'limit_cents' => 1,
        ])->assertNotFound();
        $this->spaJson('DELETE', "/api/v1/budgets/{$category->id}?month=2026-03")
            ->assertNotFound();
    }

    public function test_protected_routes_require_auth(): void
    {
        $this->spaJson('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->spaJson('GET', '/api/v1/categories')->assertUnauthorized();
        $this->spaJson('GET', '/api/v1/transactions')->assertUnauthorized();
        $this->spaJson('GET', '/api/v1/budgets')->assertUnauthorized();
        $this->spaJson('GET', '/api/v1/dashboard')->assertUnauthorized();
    }
}
