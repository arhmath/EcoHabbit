<?php

use App\Http\Controllers\Api\V1\AdminChallengeController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChallengeController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\LevelController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\WasteScanController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Publik (dibatasi laju untuk mencegah brute force)
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    // Wajib login (token Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/profile', [ProfileController::class, 'show']);
        Route::match(['put', 'post'], '/profile', [ProfileController::class, 'update']);
        Route::put('/profile/password', [ProfileController::class, 'updatePassword']);

        Route::get('/levels', [LevelController::class, 'index'])->name('levels.index');
        Route::get('/leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard.index');

        Route::get('/challenges', [ChallengeController::class, 'index'])->name('challenges.index');
        Route::post('/challenges/{challenge}/join', [ChallengeController::class, 'join'])->name('challenges.join');
        Route::post('/challenges/{challenge}/complete', [ChallengeController::class, 'complete'])->name('challenges.complete');

        Route::post('/scans', [WasteScanController::class, 'store'])->name('scans.store');
        Route::post('/scans/{submission}/confirm', [WasteScanController::class, 'confirm'])->name('scans.confirm');

        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
        Route::get('/dashboard/activity', [DashboardController::class, 'activity'])->name('dashboard.activity');

        // Khusus admin
        Route::middleware('role:admin')->prefix('admin')->group(function () {
            Route::get('/ping', fn () => response()->json(['message' => 'pong, admin']));
            Route::get('/stats', [DashboardController::class, 'adminStats'])->name('admin.stats');

            Route::get('/challenges', [AdminChallengeController::class, 'index'])->name('admin.challenges.index');
            Route::post('/challenges', [AdminChallengeController::class, 'store'])->name('admin.challenges.store');
            Route::put('/challenges/{challenge}', [AdminChallengeController::class, 'update'])->name('admin.challenges.update');
            Route::patch('/challenges/{challenge}/toggle', [AdminChallengeController::class, 'toggle'])->name('admin.challenges.toggle');

            Route::get('/users', [AdminChallengeController::class, 'users'])->name('admin.users.index');
            Route::patch('/users/{user}/status', [AdminChallengeController::class, 'updateUserStatus'])->name('admin.users.status');
        });
    });
});