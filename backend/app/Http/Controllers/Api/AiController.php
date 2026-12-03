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

        $n8nWebhookUrl = config('services.n8n.content_url');

        if (!$n8nWebhookUrl) {
            Log::critical('AiController::generate: N8N_GENERATE_CONTENT_WEBHOOK_URL is not configured.');
            return response()->json(['message' => 'Le service de génération est temporairement indisponible.'], 503);
        }

        $authHeaderName = config('services.n8n.auth_header', 'X-SocialLink-Secret');
        $authHeaderValue = config('services.n8n.auth_value');
        $headers = [];
        if ($authHeaderName && $authHeaderValue) {
            $headers[$authHeaderName] = $authHeaderValue;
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

        // DEBUG: Log exactly what we're sending to n8n
        Log::info('AiController::generate: Sending to n8n', [
            'url'     => $n8nWebhookUrl,
            'headers' => array_keys($headers), // Log header names only, not values (security)
            'auth_header_name'  => $authHeaderName,
            'auth_value_length' => $authHeaderValue ? strlen($authHeaderValue) : 0,
        ]);

        try {
            $response = Http::timeout(120)->withHeaders($headers)->post($n8nWebhookUrl, $payload);
        } catch (\Exception $e) {
            Log::error('AiController::generate: HTTP exception', [
                'message' => $e->getMessage(),
            ]);
            return response()->json([
                'message' => 'Impossible de contacter le service n8n: ' . $e->getMessage(),
            ], 503);
        }

        if ($response->failed()) {
            Log::error('AiController::generate: n8n request failed.', [
                'workspace_id' => $workspace->id,
                'status'       => $response->status(),
                'body'         => $response->body(),
            ]);

            // In local dev, expose the real error so we can debug
            $debugInfo = app()->isLocal() ? ' [n8n ' . $response->status() . ': ' . $response->body() . ']' : '';

            return response()->json([
                'message' => 'Le service de génération est temporairement indisponible. Veuillez réessayer.' . $debugInfo,
            ], 502);
        }

        // Log the raw n8n response for debugging
        $rawBody = $response->body();
        Log::info('AiController::generate: n8n raw response', [
            'workspace_id' => $workspace->id,
            'status'       => $response->status(),
            'body'         => mb_substr($rawBody, 0, 2000), // truncate for log safety
        ]);

        $generated = $response->json();

        // ─── Normalize n8n response ──────────────────────────────────────────
        // n8n may return the generated text under various key names depending
        // on the workflow's final node (e.g., text, output, content, response).
        // The frontend expects: { content: string, hashtags?: string[] }
        // We extract and normalize here to guarantee the contract.

        // If $generated is null (invalid JSON), try stripping markdown blocks
        if (!is_array($generated)) {
            $cleanBody = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($rawBody));
            $generated = json_decode($cleanBody, true);
        }

        // If n8n returns an indexed array (standard n8n node output), take first item
        if (is_array($generated) && isset($generated[0]) && is_array($generated[0])) {
            $generated = $generated[0];
        }

        // Handle nested LLM output structures
        if (is_array($generated)) {
            // If the response is wrapped in 'posts' or 'strategy_items', extract the first one
            if (isset($generated['posts']) && is_array($generated['posts']) && !empty($generated['posts'])) {
                $generated = $generated['posts'][0];
            } elseif (isset($generated['strategy_items']) && is_array($generated['strategy_items']) && !empty($generated['strategy_items'])) {
                $generated = $generated['strategy_items'][0];
            }

            // Check for nested text in common LLM response wrappers
            $nestedText = null;
            if (isset($generated['content']['parts'][0]['text'])) {
                $nestedText = $generated['content']['parts'][0]['text'];
            } elseif (isset($generated['text']) && is_string($generated['text'])) {
                $nestedText = $generated['text'];
            } elseif (isset($generated['output']) && is_string($generated['output'])) {
                $nestedText = $generated['output'];
            } elseif (isset($generated['response']) && is_string($generated['response'])) {
                $nestedText = $generated['response'];
            } elseif (isset($generated['message']) && is_string($generated['message']) && !isset($generated['content'])) {
                // Some workflows return the content under 'message'
                $nestedText = $generated['message'];
            }

            if ($nestedText) {
                // Try to parse it as JSON in case it's a stringified object
                $cleanedNested = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($nestedText));
                $decodedNested = json_decode($cleanedNested, true);
                if (is_array($decodedNested)) {
                    $generated = $decodedNested;
                } else {
                    // It's plain text — wrap it as { content: "..." }
                    $generated = ['content' => $nestedText];
                }
            }
        }

        // Final fallback: ensure 'content' key exists
        if (is_array($generated) && !isset($generated['content'])) {
            // Try common alternative keys
            if (isset($generated['text'])) {
                $generated['content'] = $generated['text'];
            } elseif (isset($generated['output'])) {
                $generated['content'] = $generated['output'];
            } elseif (isset($generated['body'])) {
                $generated['content'] = $generated['body'];
            } elseif (isset($generated['response'])) {
                $generated['content'] = $generated['response'];
            } elseif (isset($generated['caption'])) {
                $generated['content'] = $generated['caption'];
            } elseif (isset($generated['post'])) {
                $generated['content'] = $generated['post'];
            } elseif (isset($generated['generated_text'])) {
                $generated['content'] = $generated['generated_text'];
            } else {
                // Last resort: stringify the entire response so the user at least sees something
                $generated['content'] = is_string($rawBody) ? $rawBody : json_encode($generated, JSON_UNESCAPED_UNICODE);
            }
        }

        // If generated is still not an array at this point, wrap it
        if (!is_array($generated)) {
            $generated = ['content' => is_string($rawBody) ? $rawBody : ''];
        }

        // --- IMAGE GENERATION SUPPORT ---
        // If the post has an image_prompt, trigger the image generation workflow
        if (!empty($generated['image_prompt'])) {
            try {
                $imagePayload = [
                    'request_id' => (string) \Illuminate\Support\Str::uuid(),
                    'workspace_id' => $workspace->id,
                    'posts' => [
                        [
                            'post_id' => 1,
                            'image_prompt' => $generated['image_prompt'],
                        ]
                    ]
                ];
                
                $n8nService = app(\App\Services\N8nService::class);
                $imageResult = $n8nService->generateImages($imagePayload);
                
                // Extract image URL or Base64 Data URI from n8n image result.
                // FILTER_VALIDATE_URL rejects data:image/ strings, so we check both.
                $isValidImageSource = fn(mixed $v): bool =>
                    is_string($v) && trim($v) !== '' && trim($v) !== '...' &&
                    (
                        filter_var($v, FILTER_VALIDATE_URL) !== false ||
                        str_starts_with($v, 'data:image/')
                    );

                $extractImages = function (array $data) use (&$extractImages, $isValidImageSource): array {
                    $results = [];
                    if (isset($data['post_id']) && isset($data['image_url']) && $isValidImageSource($data['image_url'])) {
                        $results[] = $data;
                    }
                    // Also check image_base64 field name
                    if (isset($data['post_id']) && isset($data['image_base64']) && $isValidImageSource($data['image_base64'])) {
                        $results[] = array_merge($data, ['image_url' => $data['image_base64']]);
                    }
                    foreach ($data as $value) {
                        if (is_array($value)) {
                            $results = array_merge($results, $extractImages($value));
                        }
                    }
                    return $results;
                };

                $extractedImages = $extractImages($imageResult);
                if (!empty($extractedImages)) {
                    $generated['image_url'] = $extractedImages[0]['image_url'];
                } else {
                    // Fallback direct checks if not nested in post_id array (flat n8n response)
                    if (isset($imageResult['image_url']) && $isValidImageSource($imageResult['image_url'])) {
                        $generated['image_url'] = $imageResult['image_url'];
                    } elseif (isset($imageResult['image_base64']) && $isValidImageSource($imageResult['image_base64'])) {
                        $generated['image_url'] = $imageResult['image_base64'];
                    }
                }
            } catch (\Exception $e) {
                Log::error('AiController::generate: Image generation failed', [
                    'message' => $e->getMessage()
                ]);
            }
        }

        Log::info('AiController::generate: normalized result', [
            'content_length'  => strlen($generated['content'] ?? ''),
            'keys'            => array_keys($generated),
        ]);

        // Optionally save as draft publication
        if ($request->boolean('save_as_draft', false)) {
            // Determine image: may be a standard URL or Base64 Data URI
            $imageUrl = $generated['image_url'] ?? $generated['image_base64'] ?? null;
            $isValidImageSource = fn(mixed $v): bool =>
                is_string($v) && trim($v) !== '' && trim($v) !== '...' &&
                (
                    filter_var($v, FILTER_VALIDATE_URL) !== false ||
                    str_starts_with($v, 'data:image/')
                );

            $publication = Publication::create([
                'workspace_id' => $workspace->id,
                'body'         => $generated['content'] ?? '',
                'title'        => $generated['title'] ?? null,
                'platform'     => $validated['platform'] ?? null,
                'status'       => 'draft',
                'ai_generated' => true,
                'ai_prompt'    => $validated['prompt'],
                'metadata'     => $generated,
            ]);

            // Save image via the model mutator (setImageUrlAttribute → media_urls)
            // Done separately so Base64 Data URIs and HTTPS URLs are both handled.
            if ($imageUrl !== null && $isValidImageSource($imageUrl)) {
                $publication->image_url = $imageUrl;
                $publication->save();
                Log::info('AiController::generate: image saved to draft', [
                    'publication_id' => $publication->id,
                    'type'           => str_starts_with($imageUrl, 'data:') ? 'base64' : 'url',
                    'preview'        => mb_substr($imageUrl, 0, 80),
                ]);
            }

            // Reload so response includes computed accessors (content, image_url)
            $publication->refresh();

            return response()->json([
                'message'     => 'Contenu généré et sauvegardé en brouillon',
                'generated'   => $generated,
                'publication' => $publication,
                'post'        => $publication,
            ]);
        }

        return response()->json([
            'message'   => 'Contenu généré avec succès',
            'generated' => $generated,
        ]);
    }

/**
     * Améliorer un contenu existant (Texte, Image, ou les deux) via n8n.
     * POST /workspaces/{workspaceId}/ai/improve
     */
    public function improve(Request $request, string $workspaceId, ?string $publicationId = null)
    {
        $publicationId = $publicationId ?? $request->route('publicationId') ?? $request->route('id');

        // 1. التثبت من الـ Workspace والـ BrandProfile
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->with('brandProfile')
            ->findOrFail($workspaceId);

        // 2. Validation ديال البيانات الجاية من الفرونت إند
        $validated = $request->validate([
            'target'             => ['nullable', 'string', 'in:caption,image,both'],
            'custom_instruction' => ['nullable', 'string', 'max:1000'],
            'instruction'        => ['nullable', 'string', 'max:1000'], // Fallback
            'current_title'      => ['nullable', 'string', 'max:255'],
            'current_content'    => ['nullable', 'string', 'max:5000'],
            'text'               => ['nullable', 'string', 'max:5000'], // Fallback
            'current_image_url'  => ['nullable', 'string'],
            'platform'           => ['nullable', 'string', 'in:facebook,instagram,twitter,linkedin,tiktok,youtube,pinterest'],
        ]);

        $n8nWebhookUrl = config('services.n8n.improve_url');

        if (!$n8nWebhookUrl) {
            Log::critical('AiController::improve: N8N_IMPROVE_CONTENT_WEBHOOK_URL is not configured.');
            return response()->json(['message' => 'Le service d\'amélioration est temporairement indisponible.'], 503);
        }

        $authHeaderName = config('services.n8n.auth_header', 'X-SocialLink-Secret');
        $authHeaderValue = config('services.n8n.auth_value');
        $headers = [];
        if ($authHeaderName && $authHeaderValue) {
            $headers[$authHeaderName] = $authHeaderValue;
        }

        // 3. تجهيز الـ Brand Context والـ Payload المطابق لـ n8n
        $bp = $workspace->brandProfile;
        $target = strtolower(trim($validated['target'] ?? 'both'));
        $instruction = $validated['custom_instruction'] ?? $validated['instruction'] ?? '';
        $content = $validated['current_content'] ?? $validated['text'] ?? '';

        $payload = [
            'workspace_id'       => $workspace->id,
            'target'             => $target,
            'custom_instruction' => $instruction,
            'current_title'      => $validated['current_title'] ?? '',
            'current_content'    => $content,
            'current_image_url'  => $validated['current_image_url'] ?? '',
            'platform'           => $validated['platform'] ?? null,
            'brand_name'         => $bp?->brand_name ?? '',
            'brand_tone'         => $bp?->brand_tone ?? '',
            'language'           => $bp?->language ?? 'fr',
        ];

        try {
            $response = Http::timeout(120)->withHeaders($headers)->post($n8nWebhookUrl, $payload);
        } catch (\Exception $e) {
            Log::error('AiController::improve: HTTP exception', ['message' => $e->getMessage()]);
            return response()->json([
                'message' => 'Impossible de contacter le service n8n: ' . $e->getMessage(),
            ], 503);
        }

        if ($response->failed()) {
            Log::error('AiController::improve: n8n request failed.', [
                'workspace_id' => $workspaceId,
                'status'       => $response->status(),
                'body'         => $response->body(),
            ]);

            return response()->json([
                'message' => 'Le service d\'amélioration est temporairement indisponible. Veuillez réessayer.',
            ], 502);
        }

        $responseData = $response->json();

        // 4. Normalization ديال الـ Response الجاية من n8n
        if (is_array($responseData) && isset($responseData[0]) && is_array($responseData[0])) {
            $responseData = $responseData[0];
        }

        if (isset($responseData['posts']) && is_array($responseData['posts']) && !empty($responseData['posts'])) {
            $responseData = $responseData['posts'][0];
        }

        // استخراج رابط الصورة بغض النظر على التسمية المرجعة من n8n
        $imageUrl = $responseData['image_url'] 
                 ?? $responseData['imageUrl'] 
                 ?? ($responseData['media_urls'][0] ?? null);

        $title = $responseData['title'] ?? $validated['current_title'] ?? null;
        $improvedContent = $responseData['content'] 
                        ?? $responseData['improved_caption'] 
                        ?? $responseData['text'] 
                        ?? $content;

        $publication = null;

        if ($publicationId) {
            $publication = Publication::query()
                ->where('workspace_id', $workspaceId)
                ->find($publicationId);

            if ($publication) {
                $publication->update([
                    'title' => $title ?? $publication->title,
                    'body' => $improvedContent,
                    'media_urls' => $imageUrl ? [$imageUrl] : ($publication->media_urls ?? []),
                ]);

                $publication = $publication->fresh();
            }
        }

        $publicationPayload = $publication
            ? [
                'id' => $publication->id,
                'workspace_id' => $publication->workspace_id,
                'title' => $publication->title,
                'body' => $publication->body,
                'content' => $publication->content,
                'media_urls' => $publication->media_urls,
                'image_url' => $publication->image_url,
                'platform' => $publication->platform,
                'status' => $publication->status,
            ]
            : [
                'id' => $publicationId ? (int) $publicationId : null,
                'workspace_id' => (int) $workspaceId,
                'title' => $title,
                'body' => $improvedContent,
                'content' => $improvedContent,
                'media_urls' => $imageUrl ? [$imageUrl] : [],
                'image_url' => $imageUrl,
                'platform' => $validated['platform'] ?? null,
                'status' => 'draft',
            ];

        // 5. إرجاع الـ JSON النهائي للفرونت إند
        return response()->json([
            'success'    => true,
            'message'    => 'Contenu amélioré avec succès',
            'improved'   => $responseData,
            'title'      => $title,
            'content'    => $improvedContent,
            'image_url'  => $imageUrl,
            'publication' => $publicationPayload,
            'post'       => $publicationPayload,
            'improvements' => [
                'title' => $title,
                'content' => $improvedContent,
                'image_url' => $imageUrl,
            ],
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
