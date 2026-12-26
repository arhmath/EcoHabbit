<?php

use App\Http\Controllers\Api\V1\AdminChallengeController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChallengeController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\LevelController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RewardController;
use App\Http\Controllers\Api\V1\WasteScanController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);

        Route::get('/me', [AuthController::class, 'me']);
        Route::patch('/me', [ProfileController::class, 'update']);
        Route::get('/me/history', [ProfileController::class, 'history']);
        Route::get('/me/redemptions', [RewardController::class, 'myRedemptions']);
        Route::get('/me/point-transactions', [ProfileController::class, 'pointTransactions']);

        Route::get('/profile', [ProfileController::class, 'show']);
        Route::match(['put', 'post', 'patch'], '/profile', [ProfileController::class, 'update']);
        Route::put('/profile/password', [ProfileController::class, 'updatePassword']);

        Route::get('/levels', [LevelController::class, 'index'])->name('levels.index');
        Route::get('/levels/modules', [LevelController::class, 'modules'])->name('levels.modules');
        Route::put('/levels/{level}/reflection', [LevelController::class, 'saveReflection'])
            ->whereNumber('level')
            ->name('levels.reflection');

        Route::get('/leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard.index');

        Route::get('/challenges', [ChallengeController::class, 'index'])->name('challenges.index');
        Route::get('/challenges/{challenge}', [ChallengeController::class, 'show'])->name('challenges.show');
        Route::post('/challenges/{challenge}/join', [ChallengeController::class, 'join'])->name('challenges.join');
        Route::post('/challenges/{challenge}/complete', [ChallengeController::class, 'complete'])
            ->middleware('throttle:15,1')
            ->name('challenges.complete');
        Route::post('/challenges/{challenge}/submissions', [ChallengeController::class, 'submit'])
            ->middleware('throttle:15,1')
            ->name('challenges.submissions.store');
        Route::get('/submissions/{id}', [ChallengeController::class, 'showSubmission'])
            ->whereNumber('id')
            ->name('submissions.show');

        Route::get('/waste-categories', [WasteScanController::class, 'categories'])->name('waste.categories');
        Route::post('/waste-logs/detect', [WasteScanController::class, 'detectLive'])
            ->middleware('throttle:90,1')
            ->name('waste-logs.detect');
        Route::post('/waste-logs', [WasteScanController::class, 'storeLog'])
            ->middleware('throttle:20,1')
            ->name('waste-logs.store');
        Route::get('/waste-logs', [WasteScanController::class, 'indexLogs'])->name('waste-logs.index');
        Route::get('/waste-logs/{submission}', [WasteScanController::class, 'showLog'])->name('waste-logs.show');

        Route::post('/scans', [WasteScanController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('scans.store');
        Route::post('/scans/{submission}/confirm', [WasteScanController::class, 'confirm'])
            ->middleware('throttle:30,1')
            ->name('scans.confirm');

        Route::get('/rewards', [RewardController::class, 'index'])->name('rewards.index');
        Route::get('/rewards/{reward}', [RewardController::class, 'show'])->name('rewards.show');
        Route::post('/rewards/{reward}/redeem', [RewardController::class, 'redeem'])
            ->middleware('throttle:15,1')
            ->name('rewards.redeem');

        Route::get('/events', [EventController::class, 'index'])->name('events.index');
        Route::post('/events', [EventController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('events.store');

        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
        Route::get('/dashboard/activity', [DashboardController::class, 'activity'])->name('dashboard.activity');

        Route::middleware('role:admin')->prefix('admin')->group(function () {
            Route::get('/ping', [DashboardController::class, 'adminPing'])->name('admin.ping');
            Route::get('/stats', [DashboardController::class, 'adminStats'])->name('admin.stats');

            Route::get('/challenges', [AdminChallengeController::class, 'index'])->name('admin.challenges.index');
            Route::post('/challenges', [AdminChallengeController::class, 'store'])->name('admin.challenges.store');
            Route::put('/challenges/{challenge}', [AdminChallengeController::class, 'update'])->name('admin.challenges.update');
            Route::patch('/challenges/{challenge}', [AdminChallengeController::class, 'toggle'])->name('admin.challenges.patch');
            Route::patch('/challenges/{challenge}/toggle', [AdminChallengeController::class, 'toggle'])->name('admin.challenges.toggle');

            Route::get('/users', [AdminChallengeController::class, 'users'])->name('admin.users.index');
            Route::patch('/users/{user}', [AdminChallengeController::class, 'updateUserStatus'])->name('admin.users.patch');
            Route::patch('/users/{user}/status', [AdminChallengeController::class, 'updateUserStatus'])->name('admin.users.status');

            Route::get('/rewards', [RewardController::class, 'adminIndex'])->name('admin.rewards.index');
            Route::post('/rewards', [RewardController::class, 'adminStore'])->name('admin.rewards.store');
            Route::put('/rewards/{reward}', [RewardController::class, 'adminUpdate'])->name('admin.rewards.update');
            Route::get('/redemptions', [RewardController::class, 'adminRedemptions'])->name('admin.redemptions.index');

            Route::get('/events', [EventController::class, 'adminIndex'])->name('admin.events.index');
            Route::patch('/events/{event}/review', [EventController::class, 'adminReview'])->name('admin.events.review');
            Route::patch('/events/{event}', [EventController::class, 'adminUpdateStatus'])->name('admin.events.update');
        });
    });
});