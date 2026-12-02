<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class TransactionWriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_edit_delete_and_restore(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $create = $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 1500,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-01',
            'note' => 'Lunch',
        ]);

        $create->assertCreated()
            ->assertJsonPath('amount_cents', 1500)
            ->assertJsonPath('note', 'Lunch');

        $id = $create->json('id');

        $this->spaJson('PATCH', "/api/v1/transactions/{$id}", [
            'amount_cents' => 2000,
        ])->assertOk()
            ->assertJsonPath('amount_cents', 2000);

        $this->spaJson('DELETE', "/api/v1/transactions/{$id}")
            ->assertOk();

        $this->spaJson('GET', "/api/v1/transactions/{$id}")
            ->assertNotFound();

        $this->spaJson('POST', "/api/v1/transactions/{$id}/restore")
            ->assertOk()
            ->assertJsonPath('id', $id);
    }

    public function test_type_mismatch_and_archived_category_rejected(): void
    {
        $user = User::factory()->create();
        $expense = Category::factory()->expense()->create(['user_id' => $user->id]);
        $income = Category::factory()->income()->create(['user_id' => $user->id]);
        $archived = Category::factory()->expense()->archived()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 100,
            'category_id' => $income->id,
            'occurred_on' => '2026-03-01',
        ])->assertUnprocessable();

        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 100,
            'category_id' => $archived->id,
            'occurred_on' => '2026-03-01',
        ])->assertUnprocessable();

        // sanity: matching category works
        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 100,
            'category_id' => $expense->id,
            'occurred_on' => '2026-03-01',
        ])->assertCreated();
    }

    public function test_duplicate_guard_and_override(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $payload = [
            'type' => 'expense',
            'amount_cents' => 500,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-02',
        ];

        $this->spaJson('POST', '/api/v1/transactions', $payload)->assertCreated();

        $this->spaJson('POST', '/api/v1/transactions', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'possible_duplicate');

        $this->spaJson('POST', '/api/v1/transactions', [
            ...$payload,
            'allow_duplicate' => true,
        ])->assertCreated();
    }

    public function test_idempotent_replay_and_body_mismatch(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $payload = [
            'type' => 'expense',
            'amount_cents' => 700,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-03',
        ];

        $first = $this->spaJson('POST', '/api/v1/transactions', $payload, [
            'Idempotency-Key' => 'key-1',
        ]);
        $first->assertCreated();
        $firstId = $first->json('id');

        $replay = $this->spaJson('POST', '/api/v1/transactions', $payload, [
            'Idempotency-Key' => 'key-1',
        ]);
        $replay->assertCreated()
            ->assertJsonPath('id', $firstId);

        $this->assertSame(1, Transaction::query()->where('user_id', $user->id)->count());

        $this->spaJson('POST', '/api/v1/transactions', [
            ...$payload,
            'amount_cents' => 701,
        ], [
            'Idempotency-Key' => 'key-1',
        ])->assertUnprocessable();
    }

    public function test_large_amount_and_upcoming_flags(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01 12:00:00', 'Asia/Manila'));

        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions', [
            'type' => 'expense',
            'amount_cents' => 100_000_001,
            'category_id' => $category->id,
            'occurred_on' => '2026-03-10',
        ])->assertCreated()
            ->assertJsonPath('large_amount', true)
            ->assertJsonPath('upcoming', true);

        Carbon::setTestNow();
    }

    public function test_purge_command_force_deletes_old_soft_deletes(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $user->id]);

        $old = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
        ]);
        $old->delete();
        Transaction::withTrashed()->whereKey($old->id)->update([
            'deleted_at' => now()->subDays(31),
        ]);

        $recent = Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
        ]);
        $recent->delete();

        Artisan::call('transactions:purge');

        $this->assertDatabaseMissing('transactions', ['id' => $old->id]);
        $this->assertSoftDeleted('transactions', ['id' => $recent->id]);
    }
}
