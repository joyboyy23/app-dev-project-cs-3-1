<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\MeController;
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
    });
});

