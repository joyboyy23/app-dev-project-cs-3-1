<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\StoreBudgetAdjustmentRequest;
use App\Models\Budget;
use App\Models\BudgetAdjustment;
use App\Models\Category;
use App\Services\BudgetCalculator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BudgetAdjustmentController extends Controller
{
    public function __construct(private BudgetCalculator $calculator) {}

    public function index(Request $request): JsonResponse
    {
        $month = $this->parseMonth($request);
        $monthDate = $month.'-01';
        $user = $request->user();

        $items = BudgetAdjustment::query()
            ->forUser($user)
            ->whereDate('month', $monthDate)
            ->with(['fromCategory:id,name,color,icon', 'toCategory:id,name,color,icon'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (BudgetAdjustment $adj) => $this->serialize($adj));

        return response()->json(['items' => $items]);
    }

    public function store(StoreBudgetAdjustmentRequest $request): JsonResponse
    {
        $user = $request->user();
        $month = (string) $request->validated('month');
        $monthDate = $month.'-01';
        $currentMonth = now('Asia/Manila')->format('Y-m');

        if ($month !== $currentMonth) {
            throw ApiError::monthLocked();
        }

        $fromId = (string) $request->validated('from_category_id');
        $toId = (string) $request->validated('to_category_id');
        $amount = (int) $request->validated('amount_cents');

        $adjustment = DB::transaction(function () use ($user, $month, $monthDate, $fromId, $toId, $amount) {
            $from = Category::query()
                ->forUser($user)
                ->whereKey($fromId)
                ->lockForUpdate()
                ->firstOrFail();

            $to = Category::query()
                ->forUser($user)
                ->whereKey($toId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertActiveExpense($from, 'from_category_id');
            $this->assertActiveExpense($to, 'to_category_id');
            $this->assertHasBudgetLimit($user->id, $from->id, $monthDate, 'from_category_id');
            $this->assertHasBudgetLimit($user->id, $to->id, $monthDate, 'to_category_id');

            BudgetAdjustment::query()
                ->forUser($user)
                ->whereDate('month', $monthDate)
                ->where(function ($q) use ($fromId, $toId) {
                    $q->where('from_category_id', $fromId)
                        ->orWhere('to_category_id', $fromId)
                        ->orWhere('from_category_id', $toId)
                        ->orWhere('to_category_id', $toId);
                })
                ->lockForUpdate()
                ->get();

            $source = $this->calculator->forCategoryMonth($user->id, $from->id, $month);
            $remaining = ($source['available_cents'] ?? 0) - ($source['spent_cents'] ?? 0);

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount_cents' => ['Amount exceeds source remaining (available minus spent).'],
                ]);
            }

            $created = BudgetAdjustment::query()->create([
                'user_id' => $user->id,
                'month' => $monthDate,
                'from_category_id' => $from->id,
                'to_category_id' => $to->id,
                'amount_cents' => $amount,
            ]);

            return $created->load(['fromCategory:id,name,color,icon', 'toCategory:id,name,color,icon']);
        });

        return response()->json($this->serialize($adjustment), 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $currentMonth = now('Asia/Manila')->format('Y-m');

        $adjustment = BudgetAdjustment::query()
            ->forUser($user)
            ->whereKey($id)
            ->firstOrFail();

        $adjMonth = Carbon::parse($adjustment->month, 'Asia/Manila')->format('Y-m');
        if ($adjMonth !== $currentMonth) {
            throw ApiError::monthLocked('Undo is only allowed for the current month.');
        }

        $adjustment->delete();

        return response()->json(['message' => 'Adjustment undone.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(BudgetAdjustment $adj): array
    {
        return [
            'id' => $adj->id,
            'month' => Carbon::parse($adj->month)->format('Y-m'),
            'amount_cents' => (int) $adj->amount_cents,
            'from_category' => [
                'id' => $adj->fromCategory->id,
                'name' => $adj->fromCategory->name,
                'color' => $adj->fromCategory->color,
                'icon' => $adj->fromCategory->icon,
            ],
            'to_category' => [
                'id' => $adj->toCategory->id,
                'name' => $adj->toCategory->name,
                'color' => $adj->toCategory->color,
                'icon' => $adj->toCategory->icon,
            ],
            'created_at' => $adj->created_at?->toIso8601String(),
        ];
    }

    private function assertActiveExpense(Category $category, string $field): void
    {
        if ($category->type !== 'expense' || $category->archived_at !== null) {
            throw ValidationException::withMessages([
                $field => ['Category must be an active expense category.'],
            ]);
        }
    }

    private function assertHasBudgetLimit(string $userId, string $categoryId, string $monthDate, string $field): void
    {
        $hasExact = Budget::query()
            ->forUser($userId)
            ->where('category_id', $categoryId)
            ->whereDate('month', $monthDate)
            ->lockForUpdate()
            ->exists();

        if ($hasExact) {
            return;
        }

        // Require an explicit budget row for that month (not just fallback).
        throw ValidationException::withMessages([
            $field => ['Both categories must have a budget limit for that month.'],
        ]);
    }

    private function parseMonth(Request $request): string
    {
        $month = $request->input('month', now('Asia/Manila')->format('Y-m'));

        if (! preg_match('/^\d{4}-\d{2}$/', (string) $month)) {
            throw ValidationException::withMessages([
                'month' => ['Month must be in YYYY-MM format.'],
            ]);
        }

        return (string) $month;
    }
}
