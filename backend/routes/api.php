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


// ─── Auth public ──────────────────────────────────────────────────────────────
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);


// ─── n8n Webhook callback public ─────────────────────────────────────────────
// Sécurisé avec le header secret dans AiController::webhook()
Route::post('/n8n/webhook', [AiController::class, 'webhook']);


// ─── Protected routes ────────────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // ─── Auth ────────────────────────────────────────────────────────────────
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);


    // ─── Workspaces ──────────────────────────────────────────────────────────
    Route::apiResource('workspaces', WorkspaceController::class);


    // ─── Brand Profile ───────────────────────────────────────────────────────
    Route::prefix('workspaces/{workspaceId}/brand-profile')->group(function () {

        Route::get('/', [BrandProfileController::class, 'show']);

        Route::post(
            '/generate',
            [BrandProfileController::class, 'generate']
        );

        Route::post('/', [BrandProfileController::class, 'upsert']);

        Route::put('/', [BrandProfileController::class, 'upsert']);

        Route::delete('/', [BrandProfileController::class, 'destroy']);
    });


    // ─── Social Accounts ─────────────────────────────────────────────────────
    Route::prefix('workspaces/{workspaceId}/social-accounts')->group(function () {

        Route::get('/', [SocialAccountController::class, 'index']);

        Route::post('/', [SocialAccountController::class, 'store']);

        Route::get('/{id}', [SocialAccountController::class, 'show']);

        Route::put('/{id}', [SocialAccountController::class, 'update']);

        Route::delete('/{id}', [SocialAccountController::class, 'destroy']);
    });


    // ─── Content Strategy ────────────────────────────────────────────────────
    Route::prefix('workspaces/{workspaceId}/content-strategies')->group(function () {

        Route::get('/', [ContentStrategyController::class, 'index']);

        Route::post(
            '/generate',
            [ContentStrategyController::class, 'generate']
        );

        Route::post('/', [ContentStrategyController::class, 'store']);

        Route::get('/{id}', [ContentStrategyController::class, 'show']);

        Route::put('/{id}', [ContentStrategyController::class, 'update']);

        Route::delete('/{id}', [ContentStrategyController::class, 'destroy']);
    });


    // ─── AI / n8n ────────────────────────────────────────────────────────────
    Route::prefix('workspaces/{workspaceId}/ai')->group(function () {

        Route::post(
            '/generate',
            [AiController::class, 'generate']
        );

        Route::post(
            '/improve',
            [AiController::class, 'improve']
        );
    });


    // ─── Publications ────────────────────────────────────────────────────────
    Route::prefix('workspaces/{workspaceId}/publications')->group(function () {

        Route::get('/', [PublicationController::class, 'index']);

        Route::post('/', [PublicationController::class, 'store']);

        Route::get('/{id}', [PublicationController::class, 'show']);

        Route::put('/{id}', [PublicationController::class, 'update']);

        Route::delete('/{id}', [PublicationController::class, 'destroy']);


        // Publier une publication
        Route::post(
            '/{publicationId}/publish',
            [PublicationController::class, 'publishNow']
        );


        // Améliorer une publication avec l'IA
        Route::post(
            '/{publicationId}/improve',
            [AiController::class, 'improve']
        );
    });


    // ─── Posts ───────────────────────────────────────────────────────────────
    Route::prefix('workspaces/{workspaceId}/posts')->group(function () {

        Route::get('/', [PostController::class, 'index']);

        Route::post('/', [PostController::class, 'store']);

        Route::get('/{id}', [PostController::class, 'show']);

        Route::put('/{id}', [PostController::class, 'update']);

        Route::delete('/{id}', [PostController::class, 'destroy']);

        Route::post(
            '/{id}/improve',
            [AiController::class, 'improve']
        );
    });


    // Amélioration directe d'un post
    Route::post(
        '/posts/{id}/improve',
        [AiController::class, 'improve']
    );


    // ─── Scheduling ──────────────────────────────────────────────────────────
    Route::prefix('workspaces/{workspaceId}/scheduled-posts')->group(function () {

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


    // ─── Content Generation ──────────────────────────────────────────────────
    Route::post(
        '/workspaces/{workspaceId}/generate-content',
        [ContentGenerationController::class, 'generate']
    );


    // ─── Facebook OAuth ──────────────────────────────────────────────────────
    Route::post(
        '/social-auth/facebook/start',
        [SocialAuthController::class, 'start']
    );


    // ─── Instagram OAuth ─────────────────────────────────────────────────────
    Route::post(
        '/social-auth/instagram/start',
        [SocialAuthController::class, 'startInstagram']
    );

});