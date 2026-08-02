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
            'media_urls'          => ['nullable', 'array'],
            'media_urls.*'        => ['url'],
            'platform'            => ['nullable', 'string'],
            // Fix #9: on creation, only 'draft' is allowed.
            // Status transitions (scheduled, published, failed) are managed
            // exclusively by the scheduling workflow and n8n webhook callback.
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
        $validated = $request->validate([
            'target'             => ['required', 'string', 'in:caption,image,both'],
            'custom_instruction' => ['nullable', 'string', 'max:500'],
        ]);

        $payload = [
            'target'             => $validated['target'],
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
            // Additional context identifiers:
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

        try {
            $result = $n8nService->improvePost($payload);

            if (isset($result['success']) && $result['success'] === false) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'] ?? 'L\'amélioration a échoué.',
                ], 422);
            }

            // Extract improved post data from n8n response format:
            // { "success": true, "posts": [ { "title": "...", "content": "...", "image_url": "..." } ] }
            $improvedPostData = null;
            if (isset($result['posts']) && is_array($result['posts']) && !empty($result['posts'])) {
                $improvedPostData = $result['posts'][0];
            } elseif (isset($result[0]) && is_array($result[0])) {
                $improvedPostData = $result[0];
            } elseif (is_array($result)) {
                $improvedPostData = $result;
            }

            $updates = [];

            if ($improvedPostData) {
                // Title update
                if (isset($improvedPostData['title']) && is_string($improvedPostData['title'])) {
                    $updates['title'] = $improvedPostData['title'];
                }

                // Content / Body update
                $newContent = $improvedPostData['content']
                    ?? $improvedPostData['caption']
                    ?? $improvedPostData['text']
                    ?? $improvedPostData['body']
                    ?? null;

                if ($newContent !== null && is_string($newContent) && in_array($validated['target'], ['caption', 'both'])) {
                    $updates['body'] = $newContent;
                }

                // Image URL / Media URLs update
                $newImageUrl = $improvedPostData['image_url']
                    ?? $improvedPostData['media_url']
                    ?? null;

                if ($newImageUrl !== null && is_string($newImageUrl) && in_array($validated['target'], ['image', 'both'])) {
                    $updates['media_urls'] = [$newImageUrl];
                } elseif (isset($improvedPostData['media_urls']) && is_array($improvedPostData['media_urls']) && in_array($validated['target'], ['image', 'both'])) {
                    $updates['media_urls'] = $improvedPostData['media_urls'];
                }
            }

            if (!empty($updates)) {
                $publication->update($updates);
            }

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
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Impossible de contacter le service d\'amélioration.',
                'details' => app()->isLocal() ? $e->getMessage() : null,
            ], 503);
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'L\'amélioration a échoué.',
                'details' => app()->isLocal() ? $e->getMessage() : null,
            ], 502);
        }
    }
}
