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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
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
        $resource = new TransactionResource($transaction);
        $response = $resource->response()->setStatusCode(201);
        $body = $resource->resolve();

        if ($idempotencyKey) {
            IdempotencyKey::query()->create([
                'user_id' => $user->id,
                'key' => $idempotencyKey,
                'request_hash' => $this->requestHash($request->validated()),
                'response_status' => 201,
                'response_body' => $body,
            ]);
        }

        return $response;
    }

    public function show(Request $request, string $id): TransactionResource
    {
        $transaction = $this->findOwned($request, $id);
        $transaction->load('category');

        return new TransactionResource($transaction);
    }

    public function update(UpdateTransactionRequest $request, string $id): TransactionResource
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
        $transaction->load('category');

        return new TransactionResource($transaction->fresh()->load('category'));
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
}
