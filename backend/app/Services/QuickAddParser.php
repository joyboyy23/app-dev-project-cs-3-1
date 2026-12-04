<?php

namespace App\Services;

use App\Exceptions\ApiError;
use App\Models\Category;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class QuickAddParser
{
    /**
     * Parse natural-language text into a transaction draft for the given user.
     *
     * @return array{type: string, amount_cents: int, category_id: string, occurred_on: string, note: string|null}
     */
    public function parse(User $user, string $text): array
    {
        $apiKey = config('services.gemini.key');
        if (! is_string($apiKey) || $apiKey === '') {
            throw ApiError::quickAddUnavailable();
        }

        $categories = Category::query()
            ->forUser($user)
            ->active()
            ->orderBy('sort_order')
            ->get(['id', 'name', 'type']);

        if ($categories->isEmpty()) {
            throw ApiError::quickAddParseFailed('No categories available to assign.');
        }

        $today = Carbon::now(config('app.timezone'))->toDateString();
        $payload = $this->callGemini($apiKey, $text, $categories, $today);

        return $this->normalizeDraft($payload, $categories, $today);
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return array<string, mixed>
     */
    private function callGemini(string $apiKey, string $text, Collection $categories, string $today): array
    {
        $baseUrl = rtrim((string) config('services.gemini.base_url'), '/');
        $model = (string) config('services.gemini.model');

        $categoryLines = $categories
            ->map(fn (Category $c) => "- id={$c->id} name=\"{$c->name}\" type={$c->type}")
            ->implode("\n");

        $system = <<<PROMPT
You parse Philippine peso expense/income notes into JSON for an expense tracker.
Today (Asia/Manila) is {$today}.
Amounts are pesos; convert to integer centavos (150 pesos → 15000). Never use floats.
Choose category_id ONLY from this list (must match type):
{$categoryLines}
Relative dates: today, yesterday, weekday names relative to today. Output occurred_on as YYYY-MM-DD.
Default type is expense unless the text clearly means income (salary, allowance, paycheck).
Put merchant/detail leftovers in note (max 200 chars), or null.
Respond with a single JSON object only:
{"type":"expense"|"income","amount_cents":number,"category_id":"uuid","occurred_on":"YYYY-MM-DD","note":string|null}
PROMPT;

        $url = "{$baseUrl}/models/{$model}:generateContent";

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(25)
                ->post($url, [
                    'systemInstruction' => [
                        'parts' => [['text' => $system]],
                    ],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $text]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0,
                        'maxOutputTokens' => 300,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
        } catch (ConnectionException) {
            throw ApiError::quickAddUnavailable('Quick add service is unreachable.');
        }

        if ($response->failed()) {
            $this->throwUpstreamFailure($response);
        }

        $content = data_get($response->json(), 'candidates.0.content.parts.0.text');
        if (! is_string($content) || trim($content) === '') {
            throw ApiError::quickAddParseFailed();
        }

        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw ApiError::quickAddParseFailed();
        }

        return $decoded;
    }

    private function throwUpstreamFailure(Response $response): never
    {
        $status = $response->status();
        $body = $response->json();
        $upstream = data_get($body, 'error.message')
            ?? data_get($body, 'message')
            ?? null;

        Log::warning('Quick add Gemini request failed', [
            'status' => $status,
            'body' => Str::limit($response->body(), 500, ''),
        ]);

        if ($status === 400 || $status === 401 || $status === 403) {
            throw ApiError::quickAddUnavailable(
                is_string($upstream) && $upstream !== ''
                    ? $upstream
                    : 'Quick add API key is invalid.'
            );
        }

        if ($status === 429) {
            throw ApiError::quickAddUnavailable(
                is_string($upstream) && $upstream !== ''
                    ? $upstream
                    : 'Quick add free-tier quota exceeded. Try again later.'
            );
        }

        throw ApiError::quickAddUnavailable(
            is_string($upstream) && $upstream !== ''
                ? $upstream
                : 'Quick add service failed.'
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  Collection<int, Category>  $categories
     * @return array{type: string, amount_cents: int, category_id: string, occurred_on: string, note: string|null}
     */
    private function normalizeDraft(array $payload, Collection $categories, string $today): array
    {
        $type = $payload['type'] ?? null;
        if (! in_array($type, ['expense', 'income'], true)) {
            $type = 'expense';
        }

        $amount = $payload['amount_cents'] ?? null;
        if (! is_numeric($amount)) {
            throw ApiError::quickAddParseFailed('Could not find an amount.');
        }
        $amountCents = (int) $amount;
        if ($amountCents < 1 || $amountCents > 9_999_999_999) {
            throw ApiError::quickAddParseFailed('Amount is out of range.');
        }

        $byType = $categories->where('type', $type)->values();
        if ($byType->isEmpty()) {
            throw ApiError::quickAddParseFailed('No matching category type available.');
        }

        $categoryId = $payload['category_id'] ?? null;
        $category = is_string($categoryId)
            ? $byType->firstWhere('id', $categoryId)
            : null;

        if ($category === null) {
            $category = $byType->firstWhere(
                fn (Category $c) => Str::lower($c->name) === 'others'
            ) ?? $byType->first();
        }

        $occurredOn = $payload['occurred_on'] ?? $today;
        if (! is_string($occurredOn) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $occurredOn)) {
            throw ApiError::quickAddParseFailed('Could not understand the date.');
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $occurredOn);
            if ($date === false || $date->format('Y-m-d') !== $occurredOn) {
                throw ApiError::quickAddParseFailed('Could not understand the date.');
            }
        } catch (ApiError $e) {
            throw $e;
        } catch (\Throwable) {
            throw ApiError::quickAddParseFailed('Could not understand the date.');
        }

        $note = $payload['note'] ?? null;
        if ($note !== null) {
            if (! is_string($note)) {
                $note = null;
            } else {
                $note = trim($note);
                if ($note === '') {
                    $note = null;
                } else {
                    $note = Str::limit($note, 200, '');
                }
            }
        }

        return [
            'type' => $type,
            'amount_cents' => $amountCents,
            'category_id' => $category->id,
            'occurred_on' => $occurredOn,
            'note' => $note,
        ];
    }
}
