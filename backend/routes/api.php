<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\WorkspaceController;
use App\Http\Controllers\Api\BrandProfileController;
use App\Http\Controllers\Api\SocialAccountController;
use App\Http\Controllers\Api\ContentStrategyController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\PublicationController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\SchedulingController;
use App\Http\Controllers\Api\ContentGenerationController;
use App\Http\Controllers\SocialAuthController;





/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// ─── Auth (public) ───────────────────────────────────────────────────────────
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

// ─── n8n Webhook callback (public, secured by secret header) ─────────────────
Route::post('/n8n/webhook', [AiController::class, 'webhook']);

// ─── Protected routes ────────────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // Direct Post routes
    Route::post('/posts/{id}/improve', [PostController::class, 'improveDirect']);

    // Module 1 – Auth
    Route::get('/user',    [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Module 2 – Workspaces
    Route::apiResource('workspaces', WorkspaceController::class);

    // Module 3 – Brand Profile (one per workspace)
    Route::prefix('workspaces/{workspaceId}/brand-profile')->group(function () {
        Route::get('/',          [BrandProfileController::class, 'show']);
        Route::post('/generate', [BrandProfileController::class, 'generate']); // AI auto-generation
        Route::post('/',         [BrandProfileController::class, 'upsert']);
        Route::put('/',          [BrandProfileController::class, 'upsert']);
        Route::delete('/',       [BrandProfileController::class, 'destroy']);
    });

    // Module 4 – Social Accounts
    Route::prefix('workspaces/{workspaceId}/social-accounts')->group(function () {
        Route::get('/',        [SocialAccountController::class, 'index']);
        Route::post('/',       [SocialAccountController::class, 'store']);
        Route::get('/{id}',    [SocialAccountController::class, 'show']);
        Route::put('/{id}',    [SocialAccountController::class, 'update']);
        Route::delete('/{id}', [SocialAccountController::class, 'destroy']);
    });

    // Module 5 – Content Strategy
    Route::prefix('workspaces/{workspaceId}/content-strategies')->group(function () {
        Route::get('/',         [ContentStrategyController::class, 'index']);
        Route::post('/generate', [ContentStrategyController::class, 'generate']); // AI Strategy generation
        Route::post('/',        [ContentStrategyController::class, 'store']);
        Route::get('/{id}',     [ContentStrategyController::class, 'show']);
        Route::put('/{id}',     [ContentStrategyController::class, 'update']);
        Route::delete('/{id}',  [ContentStrategyController::class, 'destroy']);
    });

    // Module 6 – AI (n8n)
    Route::prefix('workspaces/{workspaceId}/ai')->group(function () {
        Route::post('/generate', [AiController::class, 'generate']);
        Route::post('/improve',  [AiController::class, 'improve']);
    });

    // Module 7 – Publications & Posts
    Route::prefix('workspaces/{workspaceId}/publications')->group(function () {
        Route::get('/',        [PublicationController::class, 'index']);
        Route::post('/',       [PublicationController::class, 'store']);
        Route::get('/{id}',    [PublicationController::class, 'show']);
        Route::put('/{id}',    [PublicationController::class, 'update']);
        Route::delete('/{id}', [PublicationController::class, 'destroy']);

        // Publish & Improve
        Route::post('/{id}/improve', [PublicationController::class, 'improve']);
    });

    Route::prefix('workspaces/{workspaceId}/posts')->group(function () {
        Route::get('/',        [PostController::class, 'index']);
        Route::post('/',       [PostController::class, 'store']);
        Route::get('/{id}',    [PostController::class, 'show']);
        Route::put('/{id}',    [PostController::class, 'update']);
        Route::delete('/{id}', [PostController::class, 'destroy']);

        // Publish & Improve
        Route::post('/{id}/improve', [PostController::class, 'improve']);
    });
// Module 8 – Scheduling
Route::middleware('auth:sanctum')
    ->prefix('workspaces/{workspaceId}/scheduled-posts')
    ->group(function () {

        Route::get(
            '/',
            [SchedulingController::class, 'index']
        );

        Route::post(
            '/',
            [SchedulingController::class, 'store']
        );

        Route::get(
            '/{id}',
            [SchedulingController::class, 'show']
        );

        Route::put(
            '/{id}',
            [SchedulingController::class, 'update']
        );

        Route::delete(
            '/{id}',
            [SchedulingController::class, 'destroy']
        );
    });

    // Module 9 – Content Generation
    Route::post('/workspaces/{workspaceId}/generate-content', [ContentGenerationController::class, 'generate']);

    Route::middleware('auth:sanctum')->group(function () {
    Route::post(
        '/social-auth/facebook/start',
        [SocialAuthController::class, 'start']
    );
});
Route::middleware('auth:sanctum')->group(function () {
    Route::post(
        '/social-auth/instagram/start',
        [SocialAuthController::class, 'startInstagram']
    );
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post(
    '/workspaces/{workspaceId}/publications/{publicationId}/publish',
    [PublicationController::class, 'publishNow']
);
});



});