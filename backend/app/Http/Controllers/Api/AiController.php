<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Publication;
use App\Models\ScheduledPost;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiController extends Controller
{
    /**
     * Générer du contenu avec l'IA via n8n.
     * POST /workspaces/{workspaceId}/ai/generate
     */
    public function generate(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->with('brandProfile')
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'prompt'           => ['required', 'string', 'max:2000'],
            'platform'         => ['nullable', 'string', 'in:facebook,instagram,twitter,linkedin,tiktok,youtube,pinterest'],
            'content_type'     => ['nullable', 'string', 'in:post,caption,story,thread,reel'],
            'tone'             => ['nullable', 'string', 'max:100'],
            'include_hashtags' => ['nullable', 'boolean'],
            'language'         => ['nullable', 'string', 'max:10'],
            'save_as_draft'    => ['nullable', 'boolean'],
        ]);

        $n8nWebhookUrl = config('services.n8n.webhook_url');

        if (!$n8nWebhookUrl) {
            Log::critical('AiController::generate: N8N_WEBHOOK_URL is not configured.');
            return response()->json(['message' => 'Le service de génération est temporairement indisponible.'], 503);
        }

        // Build context from brand profile
        $brandContext = [];
        if ($workspace->brandProfile) {
            $bp = $workspace->brandProfile;
            $brandContext = [
                'brand_name'      => $bp->brand_name,
                'industry'        => $bp->industry,
                'brand_tone'      => $bp->brand_tone ?? $validated['tone'] ?? null,
                'target_audience' => $bp->target_audience,
                'language'        => $bp->language ?? $validated['language'] ?? 'fr',
            ];
        }

        $payload = array_merge($validated, [
            'workspace_id'  => $workspace->id,
            'brand_context' => $brandContext,
        ]);

        $response = Http::timeout(30)->post($n8nWebhookUrl . '/generate-content', $payload);

        if ($response->failed()) {
            // Fix #8: Log the raw error internally — never expose n8n internals to the client
            Log::error('AiController::generate: n8n request failed.', [
                'workspace_id' => $workspace->id,
                'status'       => $response->status(),
                'body'         => $response->body(),
            ]);

            return response()->json([
                'message' => 'Le service de génération est temporairement indisponible. Veuillez réessayer.',
            ], 502);
        }

        $generated = $response->json();

        // Optionally save as draft publication
        if ($request->boolean('save_as_draft', false)) {
            $publication = Publication::create([
                'workspace_id' => $workspace->id,
                'body'         => $generated['content'] ?? '',
                'platform'     => $validated['platform'] ?? null,
                'status'       => 'draft',
                'ai_generated' => true,
                'ai_prompt'    => $validated['prompt'],
                'metadata'     => $generated,
            ]);

            return response()->json([
                'message'     => 'Contenu généré et sauvegardé en brouillon',
                'generated'   => $generated,
                'publication' => $publication,
            ]);
        }

        return response()->json([
            'message'   => 'Contenu généré avec succès',
            'generated' => $generated,
        ]);
    }

    /**
     * Améliorer un texte existant via n8n.
     * POST /workspaces/{workspaceId}/ai/improve
     */
    public function improve(Request $request, string $workspaceId)
    {
        Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'text'        => ['required', 'string', 'max:5000'],
            'instruction' => ['nullable', 'string', 'max:500'],
            'platform'    => ['nullable', 'string', 'in:facebook,instagram,twitter,linkedin,tiktok,youtube,pinterest'],
        ]);

        $n8nWebhookUrl = config('services.n8n.webhook_url');

        if (!$n8nWebhookUrl) {
            Log::critical('AiController::improve: N8N_WEBHOOK_URL is not configured.');
            return response()->json(['message' => 'Le service d\'amélioration est temporairement indisponible.'], 503);
        }

        $response = Http::timeout(30)->post($n8nWebhookUrl . '/improve-content', [
            'workspace_id' => $workspaceId,
            ...$validated,
        ]);

        if ($response->failed()) {
            // Fix #8: Log the raw error internally — never expose n8n internals to the client
            Log::error('AiController::improve: n8n request failed.', [
                'workspace_id' => $workspaceId,
                'status'       => $response->status(),
                'body'         => $response->body(),
            ]);

            return response()->json([
                'message' => 'Le service d\'amélioration est temporairement indisponible. Veuillez réessayer.',
            ], 502);
        }

        return response()->json([
            'message'  => 'Texte amélioré avec succès',
            'improved' => $response->json(),
        ]);
    }

    /**
     * Recevoir un callback webhook depuis n8n après publication d'un post.
     * POST /n8n/webhook  — route publique, sécurisée par secret header
     */
    public function webhook(Request $request)
    {
        // Fix #3a: Secret must always be configured — if missing, refuse the request
        $secret = config('services.n8n.webhook_secret');

        if (empty($secret)) {
            Log::critical('AiController::webhook: N8N_WEBHOOK_SECRET is not configured.');
            return response()->json(['message' => 'Service non configuré.'], 503);
        }

        // Fix #3b: Use hash_equals() to prevent timing attacks
        if (!hash_equals($secret, (string) $request->header('X-N8N-Secret', ''))) {
            Log::warning('AiController::webhook: Invalid webhook secret.', [
                'ip' => $request->ip(),
            ]);
            return response()->json(['message' => 'Non autorisé.'], 401);
        }

        $validated = $request->validate([
            'scheduled_post_id' => ['required', 'integer'],
            'status'            => ['required', 'string', 'in:published,failed'],
            'platform_post_id'  => ['nullable', 'string'],
            'error_message'     => ['nullable', 'string'],
            'n8n_execution_id'  => ['nullable', 'string'],
        ]);

        $scheduledPost = ScheduledPost::findOrFail($validated['scheduled_post_id']);

        $scheduledPost->update([
            'status'           => $validated['status'],
            'n8n_execution_id' => $validated['n8n_execution_id'] ?? $scheduledPost->n8n_execution_id,
            'error_message'    => $validated['error_message'] ?? null,
        ]);

        if ($scheduledPost->publication) {
            $scheduledPost->publication->update([
                'status'           => $validated['status'],
                'platform_post_id' => $validated['platform_post_id'] ?? null,
                'published_at'     => $validated['status'] === 'published' ? now() : null,
            ]);
        }

        Log::info('AiController::webhook: n8n callback processed.', [
            'scheduled_post_id' => $scheduledPost->id,
            'status'            => $validated['status'],
        ]);

        return response()->json(['message' => 'Webhook traité avec succès']);
    }
}
