<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BudgetAdjustmentController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\OverallBudgetController;
use App\Http\Controllers\Api\V1\TransactionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json(['status' => 'ok']);
    });

    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/signup', [AuthController::class, 'signup']);
        Route::post('/auth/login', [AuthController::class, 'login']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::patch('/me', [MeController::class, 'update']);
        Route::post('/me/password', [MeController::class, 'password']);
        Route::delete('/me', [MeController::class, 'destroy']);

        Route::get('/categories', [CategoryController::class, 'index']);
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::patch('/categories/{id}', [CategoryController::class, 'update']);
        Route::post('/categories/{id}/archive', [CategoryController::class, 'archive']);
        Route::post('/categories/{id}/unarchive', [CategoryController::class, 'unarchive']);

        Route::get('/dashboard', [DashboardController::class, 'show']);

        Route::get('/budgets', [BudgetController::class, 'index']);
        Route::get('/budgets/summary', [OverallBudgetController::class, 'summary']);
        Route::get('/budgets/overall', [OverallBudgetController::class, 'show']);
        Route::put('/budgets/overall', [OverallBudgetController::class, 'upsert']);
        Route::delete('/budgets/overall', [OverallBudgetController::class, 'destroy']);
        Route::post('/budgets/overall/defer', [OverallBudgetController::class, 'defer']);
        Route::delete('/budgets/overall/deferrals/{id}', [OverallBudgetController::class, 'destroyDeferral']);
        Route::get('/budgets/adjustments', [BudgetAdjustmentController::class, 'index']);
        Route::post('/budgets/adjustments', [BudgetAdjustmentController::class, 'store']);
        Route::delete('/budgets/adjustments/{id}', [BudgetAdjustmentController::class, 'destroy']);
        Route::put('/budgets/{category_id}', [BudgetController::class, 'upsert']);
        Route::delete('/budgets/{category_id}', [BudgetController::class, 'destroy']);

        Route::get('/transactions', [TransactionController::class, 'index']);

        Route::post('/transactions/parse', [TransactionController::class, 'parse']);
        Route::post('/transactions', [TransactionController::class, 'store']);
        Route::get('/transactions/{id}', [TransactionController::class, 'show']);
        Route::patch('/transactions/{id}', [TransactionController::class, 'update']);
        Route::delete('/transactions/{id}', [TransactionController::class, 'destroy']);
        Route::post('/transactions/{id}/restore', [TransactionController::class, 'restore']);
    });
});
