<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Support\DefaultCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QuickAddParseTest extends TestCase
{
    use RefreshDatabase;

    public function test_parses_natural_language_into_draft(): void
    {
        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.base_url' => 'https://generativelanguage.test/v1beta',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'app.timezone' => 'Asia/Manila',
        ]);

        $user = User::factory()->create();
        DefaultCategories::seedFor($user);
        $food = $user->categories()->where('name', 'Food')->firstOrFail();

        Http::fake([
            'generativelanguage.test/v1beta/models/gemini-2.5-flash-lite:generateContent' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'type' => 'expense',
                                'amount_cents' => 15000,
                                'category_id' => $food->id,
                                'occurred_on' => '2026-03-03',
                                'note' => 'jollibee',
                            ]),
                        ]],
                    ],
                ]],
            ]),
        ]);

        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions/parse', [
            'text' => 'lunch 150 jollibee yesterday',
        ])
            ->assertOk()
            ->assertJsonPath('type', 'expense')
            ->assertJsonPath('amount_cents', 15000)
            ->assertJsonPath('category_id', $food->id)
            ->assertJsonPath('occurred_on', '2026-03-03')
            ->assertJsonPath('note', 'jollibee');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/models/gemini-2.5-flash-lite:generateContent')
                && ($request['generationConfig']['responseMimeType'] ?? null) === 'application/json'
                && $request->hasHeader('x-goog-api-key', 'test-gemini-key');
        });
    }

    public function test_falls_back_when_model_returns_unknown_category(): void
    {
        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.base_url' => 'https://generativelanguage.test/v1beta',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
        ]);

        $user = User::factory()->create();
        DefaultCategories::seedFor($user);
        $others = $user->categories()->where('name', 'Others')->firstOrFail();

        Http::fake([
            'generativelanguage.test/v1beta/models/gemini-2.5-flash-lite:generateContent' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'type' => 'expense',
                                'amount_cents' => 5000,
                                'category_id' => '00000000-0000-0000-0000-000000000000',
                                'occurred_on' => '2026-03-04',
                                'note' => null,
                            ]),
                        ]],
                    ],
                ]],
            ]),
        ]);

        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions/parse', [
            'text' => 'snack 50',
        ])
            ->assertOk()
            ->assertJsonPath('category_id', $others->id)
            ->assertJsonPath('amount_cents', 5000);
    }

    public function test_empty_text_is_validation_error(): void
    {
        config(['services.gemini.key' => 'test-gemini-key']);

        $user = User::factory()->create();
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions/parse', [
            'text' => '   ',
        ])->assertUnprocessable();
    }

    public function test_missing_api_key_returns_unavailable(): void
    {
        config(['services.gemini.key' => null]);

        $user = User::factory()->create();
        Category::factory()->expense()->create(['user_id' => $user->id, 'name' => 'Food']);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions/parse', [
            'text' => 'lunch 150',
        ])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'quick_add_unavailable');
    }

    public function test_invalid_gemini_key_returns_unavailable(): void
    {
        config([
            'services.gemini.key' => 'bad-key',
            'services.gemini.base_url' => 'https://generativelanguage.test/v1beta',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
        ]);

        Http::fake([
            'generativelanguage.test/v1beta/models/*' => Http::response([
                'error' => ['message' => 'API key not valid'],
            ], 400),
        ]);

        $user = User::factory()->create();
        DefaultCategories::seedFor($user);
        $this->actingAs($user);

        $this->spaJson('POST', '/api/v1/transactions/parse', [
            'text' => 'lunch 150',
        ])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'quick_add_unavailable')
            ->assertJsonPath('error.message', 'API key not valid');
    }
}
