<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_rename_and_list_categories(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $create = $this->spaJson('POST', '/api/v1/categories', [
            'name' => 'Groceries',
            'type' => 'expense',
            'icon' => 'food',
            'color' => '#FF5C7A',
        ]);

        $create->assertCreated()
            ->assertJsonPath('name', 'Groceries');

        $id = $create->json('id');

        $this->spaJson('PATCH', "/api/v1/categories/{$id}", [
            'name' => 'Food & Drink',
        ])->assertOk()
            ->assertJsonPath('name', 'Food & Drink');

        $this->spaJson('GET', '/api/v1/categories?type=expense')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Food & Drink']);
    }

    public function test_duplicate_active_name_is_rejected(): void
    {
        $user = User::factory()->create();
        Category::factory()->expense()->create([
            'user_id' => $user->id,
            'name' => 'Food',
        ]);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/categories', [
            'name' => 'food',
            'type' => 'expense',
            'icon' => 'food',
            'color' => '#FF5C7A',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_archive_unarchive_and_others_protection(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->expense()->create([
            'user_id' => $user->id,
            'name' => 'Transport',
        ]);
        $others = Category::factory()->expense()->create([
            'user_id' => $user->id,
            'name' => 'Others',
        ]);
        $this->actingAs($user);

        $this->spaJson('POST', "/api/v1/categories/{$others->id}/archive")
            ->assertUnprocessable();

        $archived = $this->spaJson('POST', "/api/v1/categories/{$category->id}/archive");
        $archived->assertOk();
        $this->assertNotNull($archived->json('archived_at'));

        $this->spaJson('GET', '/api/v1/categories')
            ->assertOk()
            ->assertJsonMissing(['id' => $category->id]);

        $this->spaJson('GET', '/api/v1/categories?include_archived=true')
            ->assertOk()
            ->assertJsonFragment(['id' => $category->id]);

        $this->spaJson('POST', "/api/v1/categories/{$category->id}/unarchive")
            ->assertOk()
            ->assertJsonPath('archived_at', null);
    }

    public function test_user_cannot_touch_another_users_category(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $category = Category::factory()->expense()->create(['user_id' => $owner->id]);

        $this->actingAs($other);

        $this->spaJson('PATCH', "/api/v1/categories/{$category->id}", ['name' => 'Hack'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        $this->spaJson('POST', "/api/v1/categories/{$category->id}/archive")
            ->assertNotFound();
    }
}
