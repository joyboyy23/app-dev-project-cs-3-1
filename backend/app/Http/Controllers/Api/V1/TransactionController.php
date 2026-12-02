<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\StoreTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Transaction;
use App\Services\BudgetCalculator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function __construct(private BudgetCalculator $budgets) {}

    public function index(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->input('limit', 20), 1), 100);

        $baseQuery = Transaction::query()
            ->forUser($request->user())
            ->with('category');

        $this->applyFilters($baseQuery, $request);

        $dayTotals = (clone $baseQuery)
            ->reorder()
            ->selectRaw('occurred_on::text as day')
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount_cents ELSE 0 END), 0) as income_cents")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount_cents ELSE 0 END), 0) as expense_cents")
            ->groupBy('occurred_on')
            ->get()
            ->mapWithKeys(function ($row) {
                return [
                    $row->day => (int) $row->income_cents - (int) $row->expense_cents,
                ];
            })
            ->all();

        $listQuery = (clone $baseQuery)
            ->orderByDesc('occurred_on')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->filled('cursor')) {
            $cursor = $this->decodeCursor($request->string('cursor')->toString());
            $listQuery->where(function (Builder $q) use ($cursor) {
                $q->where('occurred_on', '<', $cursor['occurred_on'])
                    ->orWhere(function (Builder $q) use ($cursor) {
                        $q->where('occurred_on', '=', $cursor['occurred_on'])
                            ->where('created_at', '<', $cursor['created_at']);
                    })
                    ->orWhere(function (Builder $q) use ($cursor) {
                        $q->where('occurred_on', '=', $cursor['occurred_on'])
                            ->where('created_at', '=', $cursor['created_at'])
                            ->where('id', '<', $cursor['id']);
                    });
            });
        }

        $items = $listQuery->limit($limit + 1)->get();
        $hasMore = $items->count() > $limit;
        $items = $items->take($limit);

        $nextCursor = null;
        if ($hasMore && $items->isNotEmpty()) {
            $last = $items->last();
            $nextCursor = $this->encodeCursor(
                $last->occurred_on->toDateString(),
                $last->created_at->toIso8601String(),
                $last->id,
            );
        }

        return response()->json([
            'items' => TransactionResource::collection($items)->resolve(),
            'day_totals' => $dayTotals,
            'next_cursor' => $nextCursor,
        ]);
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $user = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');

        if ($idempotencyKey) {
            $hash = $this->requestHash($request->validated());
            $existing = IdempotencyKey::query()
                ->forUser($user)
                ->where('key', $idempotencyKey)
                ->where('created_at', '>=', now()->subDay())
                ->first();

            if ($existing) {
                if ($existing->request_hash !== $hash) {
                    throw ValidationException::withMessages([
                        'Idempotency-Key' => ['This idempotency key was used with a different request body.'],
                    ]);
                }

                return response()->json($existing->response_body, $existing->response_status);
            }
        }

        $category = $this->resolveCategory(
            $user->id,
            $request->validated('category_id'),
            $request->validated('type'),
        );

        if (! $request->boolean('allow_duplicate')) {
            $this->guardAgainstDuplicate(
                $user->id,
                (int) $request->validated('amount_cents'),
                $category->id,
                $request->validated('occurred_on'),
            );
        }

        $transaction = Transaction::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => $request->validated('type'),
            'amount_cents' => (int) $request->validated('amount_cents'),
            'occurred_on' => $request->validated('occurred_on'),
            'note' => $request->validated('note'),
        ]);

        $transaction->load('category');
        $body = $this->transactionPayload($transaction);

        if ($idempotencyKey) {
            IdempotencyKey::query()->create([
                'user_id' => $user->id,
                'key' => $idempotencyKey,
                'request_hash' => $this->requestHash($request->validated()),
                'response_status' => 201,
                'response_body' => $body,
            ]);
        }

        return response()->json($body, 201);
    }

    public function show(Request $request, string $id): TransactionResource
    {
        $transaction = $this->findOwned($request, $id);
        $transaction->load('category');

        return new TransactionResource($transaction);
    }

    public function update(UpdateTransactionRequest $request, string $id): JsonResponse
    {
        $transaction = $this->findOwned($request, $id);
        $data = $request->validated();

        $type = $data['type'] ?? $transaction->type;
        $categoryId = $data['category_id'] ?? $transaction->category_id;

        if (isset($data['type']) || isset($data['category_id'])) {
            $this->resolveCategory($request->user()->id, $categoryId, $type);
        }

        if (isset($data['amount_cents'])) {
            $data['amount_cents'] = (int) $data['amount_cents'];
        }

        $transaction->update($data);
        $transaction = $transaction->fresh()->load('category');

        return response()->json($this->transactionPayload($transaction));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $transaction = $this->findOwned($request, $id);
        $transaction->delete();

        return response()->json(['message' => 'Transaction deleted.']);
    }

    public function restore(Request $request, string $id): TransactionResource
    {
        $transaction = Transaction::query()
            ->forUser($request->user())
            ->onlyTrashed()
            ->whereKey($id)
            ->firstOrFail();

        if ($transaction->deleted_at === null
            || $transaction->deleted_at->lt(now()->subDays(30))) {
            abort(404);
        }

        $transaction->restore();
        $transaction->load('category');

        return new TransactionResource($transaction);
    }

    private function findOwned(Request $request, string $id): Transaction
    {
        return Transaction::query()
            ->forUser($request->user())
            ->whereKey($id)
            ->firstOrFail();
    }

    private function resolveCategory(string $userId, string $categoryId, string $type): Category
    {
        $category = Category::query()
            ->forUser($userId)
            ->whereKey($categoryId)
            ->firstOrFail();

        if ($category->archived_at !== null) {
            throw ValidationException::withMessages([
                'category_id' => ['Category is archived.'],
            ]);
        }

        if ($category->type !== $type) {
            throw ValidationException::withMessages([
                'category_id' => ['Category type must match the transaction type.'],
            ]);
        }

        return $category;
    }

    private function guardAgainstDuplicate(string $userId, int $amountCents, string $categoryId, string $occurredOn): void
    {
        $exists = Transaction::query()
            ->forUser($userId)
            ->where('amount_cents', $amountCents)
            ->where('category_id', $categoryId)
            ->whereDate('occurred_on', $occurredOn)
            ->where('created_at', '>=', now()->subSeconds(60))
            ->exists();

        if ($exists) {
            throw ApiError::possibleDuplicate();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requestHash(array $payload): string
    {
        ksort($payload);

        return hash('sha256', json_encode($payload));
    }

    /**
     * @return array<string, mixed>
     */
    private function transactionPayload(Transaction $transaction): array
    {
        $body = (new TransactionResource($transaction))->resolve();

        if ($transaction->type === 'expense') {
            $month = Carbon::parse($transaction->occurred_on, 'Asia/Manila')->format('Y-m');
            $computed = $this->budgets->forCategoryMonth(
                $transaction->user_id,
                $transaction->category_id,
                $month,
            );

            if (in_array($computed['status'], ['warning', 'over'], true)) {
                $body['budget_alert'] = [
                    'category_id' => $transaction->category_id,
                    'category_name' => $transaction->category?->name,
                    'percent' => $computed['percent'],
                    'status' => $computed['status'],
                    'remaining_cents' => $computed['remaining_cents'],
                    'max_hit' => $computed['max_hit'],
                    'overage_cents' => $computed['overage_cents'],
                ];
            }
        }

        return $body;
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('month')) {
            $month = $request->string('month')->toString();
            if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
                throw ValidationException::withMessages([
                    'month' => ['Month must be in YYYY-MM format.'],
                ]);
            }

            $start = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->startOfMonth()->toDateString();
            $end = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->endOfMonth()->toDateString();
            $query->whereBetween('occurred_on', [$start, $end]);
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->string('category_id')->toString());
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        if ($request->filled('q')) {
            $term = $this->escapeIlike($request->string('q')->toString());
            $query->where(function (Builder $q) use ($term) {
                $q->where('note', 'ilike', "%{$term}%")
                    ->orWhereHas('category', function (Builder $c) use ($term) {
                        $c->where('name', 'ilike', "%{$term}%");
                    });
            });
        }
    }

    private function escapeIlike(string $value): string
    {
        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $value,
        );
    }

    private function encodeCursor(string $occurredOn, string $createdAt, string $id): string
    {
        return rtrim(strtr(base64_encode(json_encode([
            'occurred_on' => $occurredOn,
            'created_at' => $createdAt,
            'id' => $id,
        ])), '+/', '-_'), '=');
    }

    /**
     * @return array{occurred_on: string, created_at: string, id: string}
     */
    private function decodeCursor(string $cursor): array
    {
        $decoded = json_decode(base64_decode(strtr($cursor, '-_', '+/')), true);

        if (! is_array($decoded)
            || ! isset($decoded['occurred_on'], $decoded['created_at'], $decoded['id'])) {
            throw ValidationException::withMessages([
                'cursor' => ['Invalid cursor.'],
            ]);
        }

        return $decoded;
    }
}
