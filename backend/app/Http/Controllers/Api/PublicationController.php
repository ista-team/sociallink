<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\PublishPostToN8nJob;
use App\Models\Publication;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\N8nService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicationController extends Controller
{
    /**
     * Lister les publications d’un workspace.
     */
    public function index(
        Request $request,
        string $workspaceId
    ): JsonResponse {
        $workspace = Workspace::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publications = $workspace->publications()
            ->with([
                'socialAccount',
                'contentStrategy',
                'scheduledPost',
            ])
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json($publications);
    }

    /**
     * Créer une publication en brouillon.
     */
    public function store(
        Request $request,
        string $workspaceId
    ): JsonResponse {
        $workspace = Workspace::query()
            ->where('user_id', $request->user()->id)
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

        /*
         * Le statut reste obligatoirement draft à la création.
         */
        $validated['status'] = 'draft';

        if (
            isset($validated['social_account_id'])
            && $validated['social_account_id']
        ) {
            $this->validateSocialAccountOwnership(
                $request,
                $workspace,
                (int) $validated['social_account_id']
            );
        }

        $publication = $workspace
            ->publications()
            ->create($validated);

        return response()->json([
            'message' =>
                'Publication créée avec succès.',

            'publication' => $publication->load([
                'socialAccount',
                'contentStrategy',
                'scheduledPost',
            ]),
        ], 201);
    }

    /**
     * Afficher une publication.
     */
    public function show(
        Request $request,
        string $workspaceId,
        string $id
    ): JsonResponse {
        $workspace = Workspace::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()
            ->with([
                'socialAccount',
                'contentStrategy',
                'scheduledPost',
            ])
            ->findOrFail($id);

        return response()->json($publication);
    }

    /**
     * Modifier une publication.
     */
    public function update(
        Request $request,
        string $workspaceId,
        string $id
    ): JsonResponse {
        $workspace = Workspace::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace
            ->publications()
            ->findOrFail($id);

        /*
         * Un post déjà en publication ou publié ne doit pas
         * être modifié librement depuis le frontend.
         */
        if (
            in_array(
                $publication->status,
                ['publishing', 'published'],
                true
            )
        ) {
            return response()->json([
                'message' =>
                    'Cette publication ne peut plus être modifiée dans son état actuel.',
            ], 422);
        }

        $validated = $request->validate([
            'social_account_id' => [
                'nullable',
                'integer',
                'exists:social_accounts,id',
            ],

            'content_strategy_id' => [
                'nullable',
                'integer',
                'exists:content_strategies,id',
            ],

            'title' => [
                'nullable',
                'string',
                'max:255',
            ],

            'body' => [
                'sometimes',
                'required',
                'string',
            ],

            'media_urls' => [
                'nullable',
                'array',
            ],

            'media_urls.*' => [
                'required',
                'string',
                'url',
            ],

            'platform' => [
                'nullable',
                'string',
            ],

            /*
             * Le frontend ne gère pas directement les transitions
             * vers publishing, published ou failed.
             */
            'status' => [
                'nullable',
                'string',
                'in:draft',
            ],

            'metadata' => [
                'nullable',
                'array',
            ],
        ]);

        if (
            isset($validated['social_account_id'])
            && $validated['social_account_id']
        ) {
            $this->validateSocialAccountOwnership(
                $request,
                $workspace,
                (int) $validated['social_account_id']
            );
        }

        $publication->update($validated);

        return response()->json([
            'message' =>
                'Publication mise à jour avec succès.',

            'publication' => $publication->fresh([
                'socialAccount',
                'contentStrategy',
                'scheduledPost',
            ]),
        ]);
    }

    /**
     * Supprimer une publication.
     */
    public function destroy(
        Request $request,
        string $workspaceId,
        string $id
    ): JsonResponse {
        $workspace = Workspace::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace
            ->publications()
            ->findOrFail($id);

        if ($publication->status === 'publishing') {
            return response()->json([
                'message' =>
                    'Une publication en cours ne peut pas être supprimée.',
            ], 422);
        }

        $publication->delete();

        return response()->json([
            'message' =>
                'Publication supprimée avec succès.',
        ]);
    }

    /**
     * Publier immédiatement ou réessayer une publication échouée.
     */
    public function publishNow(
        Request $request,
        string $workspaceId,
        string $publicationId
    ): JsonResponse {
        $workspace = Workspace::query()
            ->whereKey($workspaceId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $publication = $workspace->publications()->findOrFail($publicationId);

        $validated = $request->validate([
            'social_account_id' => [
                'required',
                'integer',
                'exists:social_accounts,id',
            ],
        ]);

        $socialAccount = $this->validateSocialAccountOwnership(
            $request,
            $workspace,
            (int) $validated['social_account_id']
        );

        $provider = strtolower(trim((string) $socialAccount->provider));

        if (!in_array($provider, ['instagram', 'facebook'], true)) {
            return response()->json([
                'message' => 'La plateforme sélectionnée n’est pas prise en charge.',
            ], 422);
        }

        $accessToken = preg_replace(
            '/\\s+/',
            '',
            trim((string) $socialAccount->access_token)
        );

        if ($accessToken === '') {
            return response()->json([
                'message' => 'Le compte social ne possède pas de token valide.',
            ], 422);
        }

        if (
            $socialAccount->token_expires_at
            && $socialAccount->token_expires_at->isPast()
        ) {
            return response()->json([
                'message' => 'Le token du compte social a expiré. Reconnectez le compte.',
            ], 422);
        }

        if (!in_array($publication->status, ['draft', 'failed'], true)) {
            $message = match ($publication->status) {
                'published' => 'Cette publication est déjà publiée.',
                'publishing' => 'Cette publication est déjà en cours de publication.',
                'scheduled' => 'Cette publication est programmée. Annulez d’abord sa programmation.',
                default => 'Cette publication ne peut pas être publiée dans son état actuel.',
            };

            return response()->json([
                'message' => $message,
            ], 422);
        }

        if (!is_string($publication->body) || trim($publication->body) === '') {
            return response()->json([
                'message' => 'Le contenu de la publication est obligatoire.',
            ], 422);
        }

        $mediaUrls = is_array($publication->media_urls)
            ? array_values(array_filter(
                $publication->media_urls,
                static fn ($url): bool =>
                    is_string($url)
                    && filter_var($url, FILTER_VALIDATE_URL) !== false
                    && (
                        str_starts_with($url, 'https://')
                        || str_starts_with($url, 'http://')
                    )
            ))
            : [];

        if (count($mediaUrls) === 0) {
            return response()->json([
                'message' => 'Une image publique valide est obligatoire pour publier.',
            ], 422);
        }

        $wasFailed = $publication->status === 'failed';
        $metadata = is_array($publication->metadata)
            ? $publication->metadata
            : [];
        $retryCount = (int) ($metadata['retry_count'] ?? 0);

        $publication->update([
            'social_account_id' => $socialAccount->id,
            'platform' => $provider,
            'status' => 'publishing',
            'metadata' => array_merge($metadata, [
                'retry_count' => $wasFailed
                    ? $retryCount + 1
                    : $retryCount,
                'last_publish_attempt_at' => now()->toISOString(),
                'last_social_account_id' => $socialAccount->id,
                'publish_error' => null,
            ]),
        ]);

        PublishPostToN8nJob::dispatch(
            $publication->id,
            $socialAccount->id
        );

        return response()->json([
            'message' => $wasFailed
                ? 'Nouvelle tentative de publication lancée.'
                : 'Publication envoyée pour publication.',
            'publication' => $publication->fresh([
                'socialAccount',
                'contentStrategy',
                'scheduledPost',
            ]),
        ], 202);
    }

    /**
     * Améliorer un post via n8n sans workspaceId dans l’URL.
     */
    public function improveDirect(
        Request $request,
        string $id,
        N8nService $n8nService
    ): JsonResponse {
        $publication = Publication::query()
            ->whereHas('workspace', function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            })
            ->with('workspace.brandProfile')
            ->findOrFail($id);

        return $this->processImprove(
            $request,
            $publication->workspace,
            $publication,
            $n8nService
        );
    }

    /**
     * Traiter la requête d’amélioration de post via n8n.
     */
    protected function processImprove(
        Request $request,
        Workspace $workspace,
        Publication $publication,
        N8nService $n8nService
    ): JsonResponse {
        $request->merge([
            'target' => strtolower(trim((string) $request->input('target', 'caption'))),
        ]);

        $validated = $request->validate([
            'target' => ['required', 'string', 'in:caption,image,both'],
            'custom_instruction' => ['nullable', 'string'],
        ]);

        $target = $validated['target'];

        $payload = [
            'target' => $target,
            'custom_instruction' => $validated['custom_instruction'] ?? '',
            'current_title' => $publication->title ?? '',
            'current_content' => $publication->body ?? '',
            'current_caption' => $publication->body ?? '',
            'current_image_url' => $publication->media_urls[0] ?? null,
            'brand_context' => [
                'brand_name' => $workspace->brandProfile?->brand_name ?? '',
                'brand_tone' => $workspace->brandProfile?->brand_tone ?? '',
                'language' => $workspace->brandProfile?->language ?? 'fr',
            ],
            'workspace_id' => $workspace->id,
            'post_id' => $publication->id,
            'platform' => $publication->platform,
            'brand_profile' => [
                'brand_name' => $workspace->brandProfile?->brand_name ?? '',
                'industry' => $workspace->brandProfile?->industry ?? '',
                'brand_tone' => $workspace->brandProfile?->brand_tone ?? '',
                'target_audience' => $workspace->brandProfile?->target_audience ?? '',
                'language' => $workspace->brandProfile?->language ?? 'fr',
            ],
        ];

        try {
            $result = $n8nService->improvePost($payload);

            if (empty($result)) {
                $freshPublication = $publication->fresh()->load([
                    'socialAccount',
                    'contentStrategy',
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Post amélioré avec succès !',
                    'publication' => $freshPublication,
                    'post' => $freshPublication,
                    'improvements' => [
                        'title' => $freshPublication->title,
                        'content' => $freshPublication->body,
                        'image_url' => $freshPublication->media_urls[0] ?? null,
                    ],
                ]);
            }

            if (($result['success'] ?? true) === false) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'] ?? 'L’amélioration a échoué.',
                ], 422);
            }

            $improvedPostData = null;

            if (!empty($result['posts'][0]) && is_array($result['posts'][0])) {
                $improvedPostData = $result['posts'][0];
            } elseif (!empty($result[0]) && is_array($result[0])) {
                $improvedPostData = $result[0];
            } elseif (!empty($result['data']) && is_array($result['data'])) {
                $improvedPostData = array_merge($result, $result['data']);
            } elseif (is_array($result)) {
                $improvedPostData = $result;
            }

            $isRealValue = static fn ($value): bool =>
                is_string($value)
                && trim($value) !== ''
                && trim($value) !== '...';

            $updates = [];

            if (is_array($improvedPostData)) {
                $newTitle = $improvedPostData['title'] ?? null;

                if ($isRealValue($newTitle)) {
                    $updates['title'] = trim($newTitle);
                }

                $contentSources = [
                    $improvedPostData['improved_content'] ?? null,
                    $improvedPostData['content'] ?? null,
                    $improvedPostData['caption'] ?? null,
                    $result['data']['content'] ?? null,
                    $result['data']['caption'] ?? null,
                    $result['posts'][0]['content'] ?? null,
                    $improvedPostData['text'] ?? null,
                    $improvedPostData['body'] ?? null,
                ];

                foreach ($contentSources as $source) {
                    if ($isRealValue($source)) {
                        if (in_array($target, ['caption', 'both'], true)) {
                            $updates['body'] = stripcslashes($source);
                        }
                        break;
                    }
                }

                $isValidImageSource = static fn ($value): bool =>
                    is_string($value)
                    && trim($value) !== ''
                    && trim($value) !== '...'
                    && (
                        filter_var($value, FILTER_VALIDATE_URL) !== false
                        || str_starts_with($value, 'data:image/')
                    );

                $imageSources = [
                    $improvedPostData['image_url'] ?? null,
                    $improvedPostData['image_base64'] ?? null,
                    $improvedPostData['media_url'] ?? null,
                    $improvedPostData['imageUrl'] ?? null,
                    $result['data']['image_url'] ?? null,
                    $result['data']['image_base64'] ?? null,
                    $result['posts'][0]['image_url'] ?? null,
                ];

                foreach ($imageSources as $source) {
                    if ($isValidImageSource($source)) {
                        if (in_array($target, ['image', 'both'], true)) {
                            $updates['media_urls'] = [$source];
                        }
                        break;
                    }
                }

                if (
                    !isset($updates['media_urls'])
                    && isset($improvedPostData['media_urls'])
                    && is_array($improvedPostData['media_urls'])
                    && in_array($target, ['image', 'both'], true)
                ) {
                    $validUrls = array_values(array_filter(
                        $improvedPostData['media_urls'],
                        $isValidImageSource
                    ));

                    if ($validUrls !== []) {
                        $updates['media_urls'] = $validUrls;
                    }
                }
            }

            if ($updates !== []) {
                $publication->update($updates);
            }

            $freshPublication = $publication->fresh()->load([
                'socialAccount',
                'contentStrategy',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Post amélioré avec succès !',
                'publication' => $freshPublication,
                'post' => $freshPublication,
                'improvements' => [
                    'title' => $freshPublication->title,
                    'content' => $freshPublication->body,
                    'image_url' => $freshPublication->media_urls[0] ?? null,
                ],
            ]);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Impossible de contacter le service d’amélioration.',
                'details' => app()->isLocal() ? $e->getMessage() : null,
            ], 503);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'L’amélioration a échoué.',
                'details' => app()->isLocal()
                    ? '[' . get_class($e) . '] ' . $e->getMessage()
                    : null,
            ], 502);
        }
    }

    /**
     * Vérifier que le compte social appartient au même utilisateur
     * et au même workspace.
     */
    private function validateSocialAccountOwnership(
        Request $request,
        Workspace $workspace,
        int $socialAccountId
    ): SocialAccount {
        return SocialAccount::query()
            ->whereKey($socialAccountId)
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }
}