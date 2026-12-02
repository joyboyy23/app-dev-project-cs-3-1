<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\DeferOverallBudgetRequest;
use App\Http\Requests\Budget\UpsertOverallBudgetRequest;
use App\Models\BudgetDeferral;
use App\Models\OverallBudget;
use App\Services\BudgetReporter;
use App\Services\OverallBudgetCalculator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OverallBudgetController extends Controller
{
    public function __construct(
        private OverallBudgetCalculator $overall,
        private BudgetReporter $budgets,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $month = $this->parseMonth($request);

        return response()->json($this->overall->forMonth($request->user(), $month));
    }

    public function upsert(UpsertOverallBudgetRequest $request): JsonResponse
    {
        $month = $this->parseMonth($request);
        $monthDate = $month.'-01';
        $user = $request->user();

        OverallBudget::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'month' => $monthDate,
            ],
            [
                'limit_cents' => (int) $request->validated('limit_cents'),
            ],
        );

        return response()->json($this->overall->forMonth($user, $month));
    }

    public function destroy(Request $request): JsonResponse
    {
        $month = $this->parseMonth($request);
        $monthDate = $month.'-01';
        $user = $request->user();

        OverallBudget::query()
            ->forUser($user)
            ->whereDate('month', $monthDate)
            ->delete();

        return response()->json(['message' => 'Overall budget removed.']);
    }

    public function defer(DeferOverallBudgetRequest $request): JsonResponse
    {
        $month = $this->parseMonth($request);
        $currentMonth = now('Asia/Manila')->format('Y-m');
        $user = $request->user();

        if ($month !== $currentMonth) {
            throw ApiError::monthLocked('Deferrals are only allowed for the current month.');
        }

        $deferral = DB::transaction(function () use ($request, $user, $month) {
            OverallBudget::query()
                ->forUser($user)
                ->lockForUpdate()
                ->get();

            BudgetDeferral::query()
                ->forUser($user)
                ->whereDate('from_month', $month.'-01')
                ->lockForUpdate()
                ->get();

            $payload = $this->overall->forMonth($user, $month);

            if ($payload['base_limit_cents'] === null) {
                throw ValidationException::withMessages([
                    'month' => ['Set a monthly maximum before moving extra to next month.'],
                ]);
            }

            $deferrable = (int) $payload['deferrable_cents'];
            $amount = $request->filled('amount_cents')
                ? (int) $request->validated('amount_cents')
                : $deferrable;

            if ($amount <= 0 || $amount > $deferrable) {
                throw ValidationException::withMessages([
                    'amount_cents' => ['Amount must be > 0 and <= deferrable overage.'],
                ]);
            }

            $from = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->startOfMonth();
            $to = $from->copy()->addMonth();

            return BudgetDeferral::query()->create([
                'user_id' => $user->id,
                'from_month' => $from->toDateString(),
                'to_month' => $to->toDateString(),
                'amount_cents' => $amount,
            ]);
        });

        return response()->json([
            'id' => $deferral->id,
            'amount_cents' => (int) $deferral->amount_cents,
            'from_month' => Carbon::parse($deferral->from_month)->format('Y-m'),
            'to_month' => Carbon::parse($deferral->to_month)->format('Y-m'),
            'overall' => $this->overall->forMonth($user, $month),
        ], 201);
    }

    public function destroyDeferral(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $currentMonth = now('Asia/Manila')->format('Y-m');

        $deferral = BudgetDeferral::query()
            ->forUser($user)
            ->whereKey($id)
            ->firstOrFail();

        $fromMonth = Carbon::parse($deferral->from_month, 'Asia/Manila')->format('Y-m');
        if ($fromMonth !== $currentMonth) {
            throw ApiError::monthLocked('Undo is only allowed for the current month\'s deferrals.');
        }

        $deferral->delete();

        return response()->json(['message' => 'Deferral undone.']);
    }

    public function summary(Request $request): JsonResponse
    {
        $month = $this->parseMonth($request);

        return response()->json(
            $this->overall->summary($request->user(), $month, $this->budgets)
        );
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
