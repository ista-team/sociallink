<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Publication;
use App\Models\Workspace;
use App\Services\N8nService;
use Illuminate\Http\Request;

class PublicationController extends Controller
{
    /**
     * Lister les publications d'un workspace.
     */
    public function index(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publications = $workspace->publications()
            ->with(['socialAccount', 'contentStrategy', 'scheduledPost'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($publications);
    }

    /**
     * Créer une publication.
     */
    public function store(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'social_account_id'   => ['nullable', 'integer', 'exists:social_accounts,id'],
            'content_strategy_id' => ['nullable', 'integer', 'exists:content_strategies,id'],
            'title'               => ['nullable', 'string', 'max:255'],
            'body'                => ['required', 'string'],
            // Accept standard HTTPS URLs and Base64 Data URIs (data:image/...;base64,...)
            'media_urls'          => ['nullable', 'array'],
            'media_urls.*'        => ['string', function (string $attribute, mixed $value, \Closure $fail) {
                $isUrl    = filter_var($value, FILTER_VALIDATE_URL) !== false;
                $isBase64 = is_string($value) && str_starts_with($value, 'data:image/');
                if (!$isUrl && !$isBase64) {
                    $fail("The {$attribute} must be a valid URL or a Base64 image data URI.");
                }
            }],
            'platform'            => ['nullable', 'string'],
            'status'              => ['nullable', 'string', 'in:draft'],
            'ai_generated'        => ['nullable', 'boolean'],
            'ai_prompt'           => ['nullable', 'string'],
            'metadata'            => ['nullable', 'array'],
        ]);

        $publication = $workspace->publications()->create($validated);

        return response()->json([
            'message'     => 'Publication créée avec succès',
            'publication' => $publication->load(['socialAccount', 'contentStrategy']),
        ], 201);
    }

    /**
     * Afficher une publication.
     */
    public function show(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()
            ->with(['socialAccount', 'contentStrategy', 'scheduledPost'])
            ->findOrFail($id);

        return response()->json($publication);
    }

    /**
     * Mettre à jour une publication.
     */
    public function update(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()->findOrFail($id);

        $validated = $request->validate([
            'social_account_id'   => ['nullable', 'integer', 'exists:social_accounts,id'],
            'content_strategy_id' => ['nullable', 'integer', 'exists:content_strategies,id'],
            'title'               => ['nullable', 'string', 'max:255'],
            'body'                => ['required', 'string'],
            'media_urls'          => ['nullable', 'array'],
            'media_urls.*'        => ['url'],
            'platform'            => ['nullable', 'string'],
            'status'              => ['nullable', 'string', 'in:draft,scheduled,published,failed'],
            'metadata'            => ['nullable', 'array'],
        ]);

        $publication->update($validated);

        return response()->json([
            'message'     => 'Publication mise à jour avec succès',
            'publication' => $publication->load(['socialAccount', 'contentStrategy']),
        ]);
    }

    /**
     * Supprimer une publication.
     */
    public function destroy(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()->findOrFail($id);
        $publication->delete();

        return response()->json(['message' => 'Publication supprimée avec succès']);
    }

    /**
     * Publier automatiquement un post via n8n.
     */
    public function publish(Request $request, string $workspaceId, string $id, N8nService $n8nService)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->with('brandProfile')
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()
            ->with('socialAccount')
            ->findOrFail($id);

        if ($publication->status === 'published') {
            return response()->json(['message' => 'Ce post est déjà publié.'], 422);
        }

        $payload = [
            'workspace_id'  => $workspace->id,
            'post_id'       => $publication->id,
            'platform'      => $publication->platform,
            'title'         => $publication->title,
            'caption'       => $publication->body,
            'image_url'     => $publication->media_urls[0] ?? null,
            'brand_name'    => $workspace->brandProfile?->brand_name,
        ];

        // If a social account is linked, include the access token
        if ($publication->socialAccount) {
            $payload['access_token'] = $publication->socialAccount->access_token;
            $payload['account_id']   = $publication->socialAccount->account_id;
        }

        try {
            $result = $n8nService->publishPost($payload);

            $publication->update([
                'status'       => 'published',
                'published_at' => now(),
                'platform_post_id' => $result['post_id'] ?? $result['platform_post_id'] ?? null,
                'metadata'     => array_merge($publication->metadata ?? [], [
                    'publish_result' => $result,
                ]),
            ]);

            return response()->json([
                'message'     => 'Publication publiée avec succès !',
                'publication' => $publication->fresh()->load(['socialAccount', 'contentStrategy']),
            ]);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            report($e);
            return response()->json([
                'message' => 'Impossible de contacter le service de publication.',
                'details' => app()->isLocal() ? $e->getMessage() : null,
            ], 503);
        } catch (\Throwable $e) {
            report($e);

            $publication->update(['status' => 'failed']);

            return response()->json([
                'message' => 'La publication a échoué.',
                'details' => app()->isLocal() ? $e->getMessage() : null,
            ], 502);
        }
    }

    /**
     * Améliorer un post existant via n8n.
     */
    /**
     * Améliorer un post existant via n8n.
     */
    public function improve(Request $request, string $workspaceId, string $id, N8nService $n8nService)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->with('brandProfile')
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()->findOrFail($id);

        return $this->processImprove($request, $workspace, $publication, $n8nService);
    }

    /**
     * Améliorer un post via n8n sans workspaceId dans l'URL (POST /api/posts/{id}/improve).
     */
    public function improveDirect(Request $request, string $id, N8nService $n8nService)
    {
        $publication = Publication::whereHas('workspace', function ($query) use ($request) {
            $query->where('user_id', $request->user()->id);
        })->with('workspace.brandProfile')->findOrFail($id);

        return $this->processImprove($request, $publication->workspace, $publication, $n8nService);
    }

    /**
     * Traiter la requête d'amélioration de post n8n.
     */
    protected function processImprove(Request $request, Workspace $workspace, Publication $publication, N8nService $n8nService)
    {
        // Normalize target to lowercase before validation so "Caption" → "caption" etc.
        $request->merge([
            'target' => strtolower(trim((string) $request->input('target', ''))),
        ]);

        $validated = $request->validate([
            'target'             => ['required', 'string', 'in:caption,image,both'],
            'custom_instruction' => ['nullable', 'string', 'max:500'],
        ]);

        // Ensure target is always one of the three exact values the n8n Switch node expects.
        $target = match ($validated['target']) {
            'caption' => 'caption',
            'image'   => 'image',
            'both'    => 'both',
            default   => 'caption',
        };

        $payload = [
            // ── n8n Switch node key — MUST be exactly one of: caption | image | both ──
            'target'             => $target,
            'custom_instruction' => $validated['custom_instruction'] ?? '',
            'current_title'      => $publication->title ?? '',
            'current_content'    => $publication->body ?? '',
            'current_caption'    => $publication->body ?? '',
            'current_image_url'  => $publication->media_urls[0] ?? null,
            'brand_context'      => [
                'brand_name' => $workspace->brandProfile?->brand_name ?? '',
                'brand_tone' => $workspace->brandProfile?->brand_tone ?? '',
                'language'   => $workspace->brandProfile?->language ?? 'fr',
            ],
            'workspace_id'       => $workspace->id,
            'post_id'            => $publication->id,
            'platform'           => $publication->platform,
            'brand_profile'      => [
                'brand_name'      => $workspace->brandProfile?->brand_name ?? '',
                'industry'        => $workspace->brandProfile?->industry ?? '',
                'brand_tone'      => $workspace->brandProfile?->brand_tone ?? '',
                'target_audience' => $workspace->brandProfile?->target_audience ?? '',
                'language'        => $workspace->brandProfile?->language ?? 'fr',
            ],
        ];

        \Illuminate\Support\Facades\Log::info('PublicationController::processImprove: Dispatching to n8n', [
            'webhook_url' => config('services.n8n.improve_url'),
            'post_id'     => $publication->id,
            'target'      => $payload['target'],
            'payload_keys'=> array_keys($payload),
        ]);

        try {
            $result = $n8nService->improvePost($payload);

            \Illuminate\Support\Facades\Log::info('PublicationController::processImprove: n8n result received', [
                'post_id'     => $publication->id,
                'target'      => $target,
                'result_keys' => is_array($result) ? array_keys($result) : gettype($result),
                'result_empty'=> empty($result),
            ]);

            // n8n returned empty body — workflow ran successfully but sent no improved data.
            // Return the existing publication as-is (success without mutation).
            if (empty($result)) {
                $freshPublication = $publication->fresh()->load(['socialAccount', 'contentStrategy']);
                return response()->json([
                    'success'      => true,
                    'message'      => 'Post amélioré avec succès !',
                    'publication'  => $freshPublication,
                    'post'         => $freshPublication,
                    'improvements' => [
                        'title'     => $freshPublication->title,
                        'content'   => $freshPublication->body,
                        'image_url' => $freshPublication->media_urls[0] ?? null,
                    ],
                ], 200);
            }

            if (isset($result['success']) && $result['success'] === false) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'] ?? 'L\'amélioration a échoué.',
                ], 422);
            }

            // ── Extract improved post data ───────────────────────────────────────
            // n8n may return improved data in multiple shapes. Priority order:
            //   1. posts[0]          — { posts: [{ title, content, image_url }] }
            //   2. result[0]         — [ { title, content, image_url } ]
            //   3. result['data']    — { data: { content, caption, image_url } }
            //   4. root-level result — { improved_content, content, title, image_url, ... }
            $improvedPostData = null;
            if (isset($result['posts']) && is_array($result['posts']) && !empty($result['posts'])) {
                $improvedPostData = $result['posts'][0];
            } elseif (isset($result[0]) && is_array($result[0])) {
                $improvedPostData = $result[0];
            } elseif (isset($result['data']) && is_array($result['data']) && !empty($result['data'])) {
                // Merge root-level keys so title/image_url from root are also available
                $improvedPostData = array_merge($result, $result['data']);
            } elseif (is_array($result) && !empty($result)) {
                $improvedPostData = $result;
            }

            \Illuminate\Support\Facades\Log::info('PublicationController::processImprove: extracted improved data', [
                'post_id'           => $publication->id,
                'target'            => $target,
                'improvedPostData'  => $improvedPostData ? array_map(
                    fn($v) => is_string($v) ? mb_substr($v, 0, 120) : $v,
                    $improvedPostData
                ) : null,
            ]);

            // Helper: reject n8n placeholder values ("...", empty strings)
            $isRealValue = fn(?string $v): bool =>
                $v !== null && trim($v) !== '' && trim($v) !== '...';

            $updates = [];

            if ($improvedPostData) {
                // ── Title ──────────────────────────────────────────────────────────
                $newTitle = $improvedPostData['title'] ?? null;
                if (is_string($newTitle) && $isRealValue($newTitle)) {
                    $updates['title'] = trim($newTitle);
                }

                // ── Caption / Content — full fallback chain ────────────────────────
                // n8n may use: improved_content, content, caption, text, body.
                // Also check nested $result['data'] paths explicitly.
                $newContent = null;
                $contentSources = [
                    $improvedPostData['improved_content'] ?? null,
                    $improvedPostData['content']          ?? null,
                    $improvedPostData['caption']          ?? null,
                    $result['data']['content']            ?? null,
                    $result['data']['caption']            ?? null,
                    $result['posts'][0]['content']        ?? null,
                    $improvedPostData['text']             ?? null,
                    $improvedPostData['body']             ?? null,
                ];
                foreach ($contentSources as $src) {
                    if (is_string($src) && $isRealValue($src)) {
                        $newContent = $src;
                        break;
                    }
                }

                if ($newContent !== null && in_array($target, ['caption', 'both'])) {
                    // Convert literal \n escape sequences to real newline characters
                    $updates['body'] = stripcslashes($newContent);
                }

                // ── Image URL / Base64 ────────────────────────────────────────────
                // n8n image workflows may return either:
                //   a) A standard HTTPS URL:        "https://..."
                //   b) A Base64 Data URI:            "data:image/png;base64,..."
                // FILTER_VALIDATE_URL rejects (b), so we use a dedicated helper.
                $isValidImageSource = fn(?string $v): bool =>
                    is_string($v) &&
                    $isRealValue($v) &&
                    (
                        filter_var($v, FILTER_VALIDATE_URL) !== false ||
                        str_starts_with($v, 'data:image/')
                    );

                $newImageUrl = null;
                $imageSources = [
                    $improvedPostData['image_url']    ?? null,
                    $improvedPostData['image_base64'] ?? null,
                    $improvedPostData['media_url']    ?? null,
                    $improvedPostData['imageUrl']     ?? null,
                    $result['data']['image_url']      ?? null,
                    $result['data']['image_base64']   ?? null,
                    $result['posts'][0]['image_url']  ?? null,
                ];
                foreach ($imageSources as $src) {
                    if ($isValidImageSource($src)) {
                        $newImageUrl = $src;
                        break;
                    }
                }

                if ($newImageUrl !== null && in_array($target, ['image', 'both'])) {
                    // Route through the setImageUrlAttribute mutator — handles JSON encoding.
                    $updates['image_url'] = $newImageUrl;
                    \Illuminate\Support\Facades\Log::info('PublicationController::processImprove: image accepted', [
                        'post_id' => $publication->id,
                        'type'    => str_starts_with($newImageUrl, 'data:') ? 'base64' : 'url',
                        'preview' => mb_substr($newImageUrl, 0, 80),
                    ]);
                } elseif (
                    isset($improvedPostData['media_urls']) &&
                    is_array($improvedPostData['media_urls']) &&
                    in_array($target, ['image', 'both'])
                ) {
                    // Filter out placeholder "..." and invalid entries from the array
                    $validUrls = array_values(array_filter(
                        $improvedPostData['media_urls'],
                        fn($u) => $isValidImageSource($u)
                    ));
                    if (!empty($validUrls)) {
                        $updates['media_urls'] = $validUrls;
                    }
                }
            }

            \Illuminate\Support\Facades\Log::info('PublicationController::processImprove: applying DB updates', [
                'post_id' => $publication->id,
                'updates' => array_map(fn($v) => is_string($v) ? mb_substr($v, 0, 120) : $v, $updates),
            ]);

            if (!empty($updates)) {
                $publication->update($updates);
                // Sync in-memory model state after mass-update
                $publication->refresh();
            }

            $freshPublication = $publication->load(['socialAccount', 'contentStrategy']);

            return response()->json([
                'success'      => true,
                'message'      => 'Post amélioré avec succès !',
                'publication'  => $freshPublication,
                'post'         => $freshPublication,
                // 'content' uses the model accessor (getContentAttribute → body)
                // 'image_url' uses the model accessor (getImageUrlAttribute → media_urls[0])
                'improvements' => [
                    'title'     => $freshPublication->title,
                    'content'   => $freshPublication->content,
                    'image_url' => $freshPublication->image_url,
                ],
            ], 200);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            report($e);
            \Illuminate\Support\Facades\Log::error('PublicationController::processImprove: n8n connection failed', [
                'post_id' => $publication->id,
                'target'  => $payload['target'] ?? null,
                'message' => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Impossible de contacter le service d\'amélioration.',
                'details' => app()->isLocal() ? $e->getMessage() : null,
            ], 503);
        } catch (\Throwable $e) {
            report($e);
            \Illuminate\Support\Facades\Log::error('PublicationController::processImprove: n8n improve failed', [
                'post_id'        => $publication->id,
                'target'         => $payload['target'] ?? null,
                'exception_class'=> get_class($e),
                'message'        => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'L\'amélioration a échoué.',
                'details' => app()->isLocal() ? '[' . get_class($e) . '] ' . $e->getMessage() : null,
            ], 502);
        }
    }
}
