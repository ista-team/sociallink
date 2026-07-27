<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\N8nService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ContentGenerationController extends Controller
{
    public function generate(
        Request $request,
        string $workspaceId,
        N8nService $n8nService
    ): JsonResponse {
        set_time_limit(300);

        $validated = $request->validate([
            'topic' => [
                'required',
                'string',
                'max:500',
            ],
            'platform' => [
                'required',
                'string',
                Rule::in([
                    'facebook',
                    'instagram',
                    'linkedin',
                    'x',
                    'tiktok',
                ]),
            ],
            'number_of_posts' => [
                'nullable',
                'integer',
                'min:1',
                'max:5',
            ],
        ]);

        $workspace = Workspace::query()
            ->where('user_id', $request->user()->id)
            ->with('brandProfile')
            ->findOrFail($workspaceId);

        if (!$workspace->brandProfile) {
            return response()->json([
                'message' => 'Veuillez compléter le Brand Profile avant de générer du contenu.',
            ], 422);
        }

        $requestId = (string) Str::uuid();

        $payload = [
            'request_id' => $requestId,
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,

            'topic' => $validated['topic'],
            'platform' => $validated['platform'],
            'number_of_posts' => $validated['number_of_posts'] ?? 3,

            'brand_profile' => [
                'brand_name' => $workspace->brandProfile->brand_name,
                'industry' => $workspace->brandProfile->industry,
                'website' => $workspace->brandProfile->website,
                'products_services' => $workspace->brandProfile->products_services,
                'target_audience' => $workspace->brandProfile->target_audience,
                'brand_tone' => $workspace->brandProfile->brand_tone,
                'language' => $workspace->brandProfile->language,
                'country' => $workspace->brandProfile->country,
                'brand_colors' => $workspace->brandProfile->brand_colors,
                'ai_summary' => $workspace->brandProfile->ai_summary,
            ],
        ];

        try {
            /*
            |--------------------------------------------------------------------------
            | 1. Appeler le workflow 1 : génération du contenu
            |--------------------------------------------------------------------------
            */

            $contentResult = $n8nService->generateContent($payload);

            $posts = $contentResult['posts']
                ?? $contentResult['data']['posts']
                ?? [];

            if (!is_array($posts) || empty($posts)) {
                return response()->json([
                    'message' => 'Le workflow n8n n’a retourné aucune publication.',
                    'details' => app()->isLocal()
                        ? $contentResult
                        : null,
                ], 502);
            }

            // Sanitize and extract exactly what we need for each post
            $posts = collect($posts)->map(function ($post, $index) {
                // Ensure content is a string
                $content = $post['content'] ?? $post['body'] ?? $post['text'] ?? '';
                if (is_array($content)) {
                    // Try to find the actual text if it's nested
                    $content = $content['text'] ?? $content['body'] ?? json_encode($content, JSON_UNESCAPED_UNICODE);
                }

                return [
                    'id'           => $post['id'] ?? $index + 1,
                    'title'        => is_string($post['title'] ?? null) ? $post['title'] : 'Post ' . ($index + 1),
                    'content'      => is_string($content) ? trim($content) : '',
                    'image_prompt' => is_string($post['image_prompt'] ?? null) ? trim($post['image_prompt']) : null,
                    'hashtags'     => is_array($post['hashtags'] ?? null) ? $post['hashtags'] : [],
                ];
            })->all();

            /*
            |--------------------------------------------------------------------------
            | 2. Préparer les prompts pour le workflow 2
            |--------------------------------------------------------------------------
            */

            $imagePosts = collect($posts)
                ->map(function (array $post, int $index): array {
                    return [
                        'post_id' => $post['id'] ?? $index + 1,
                        'image_prompt' => $post['image_prompt'] ?? null,
                    ];
                })
                ->filter(function (array $post): bool {
                    return !empty($post['image_prompt']);
                })
                ->values()
                ->all();

            /*
            |--------------------------------------------------------------------------
            | 3. Si aucun prompt image n’a été généré
            |--------------------------------------------------------------------------
            */

            if (empty($imagePosts)) {
                $postsWithoutImages = collect($posts)
                    ->map(function (array $post): array {
                        return [
                            ...$post,
                            'image_url' => null,
                        ];
                    })
                    ->values()
                    ->all();

                return response()->json([
                    'message' => 'Contenus générés sans prompts d’image.',
                    'data' => [
                        'success' => true,
                        'request_id' => $requestId,
                        'workspace_id' => $workspace->id,
                        'posts' => $postsWithoutImages,
                    ],
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | 4. Appeler le workflow 2 : génération des images
            |--------------------------------------------------------------------------
            */

            $imagePayload = [
                'request_id' => $requestId,
                'workspace_id' => $workspace->id,
                'posts' => $imagePosts,
            ];

            $imageResult = $n8nService->generateImages($imagePayload);

            /*
            |--------------------------------------------------------------------------
            | 5. Extraire récursivement post_id + image_url
            |--------------------------------------------------------------------------
            |
            | Cette fonction accepte plusieurs formats de réponse n8n :
            |
            | [
            |   [
            |       "post_id" => 1,
            |       "image_url" => "https://..."
            |   ]
            | ]
            |
            | ou :
            |
            | [
            |   "images" => [
            |       [
            |           "post_id" => 1,
            |           "image_url" => "https://..."
            |       ]
            |   ]
            | ]
            |
            | ou avec des niveaux data/json/output imbriqués.
            |
            */

            $extractImages = function (
                array $data
            ) use (&$extractImages): array {
                $results = [];

                if (
                    isset($data['post_id'])
                    && isset($data['image_url'])
                    && is_string($data['image_url'])
                    && $data['image_url'] !== ''
                ) {
                    $results[] = [
                        'post_id' => $data['post_id'],
                        'image_prompt' => $data['image_prompt'] ?? null,
                        'image_url' => $data['image_url'],
                    ];
                }

                foreach ($data as $value) {
                    if (is_array($value)) {
                        $results = array_merge(
                            $results,
                            $extractImages($value)
                        );
                    }
                }

                return $results;
            };

            $extractedImages = $extractImages($imageResult);

            $images = collect($extractedImages)
                ->keyBy(function (array $image): string {
                    return (string) $image['post_id'];
                });

            /*
            |--------------------------------------------------------------------------
            | 6. Fusionner chaque publication avec son image
            |--------------------------------------------------------------------------
            */

            $completePosts = collect($posts)
                ->map(function (
                    array $post,
                    int $index
                ) use ($images): array {
                    $postId = (string) ($post['id'] ?? $index + 1);

                    $image = $images->get($postId);

                    return [
                        ...$post,
                        'image_url' => $image['image_url'] ?? null,
                    ];
                })
                ->values()
                ->all();

            /*
            |--------------------------------------------------------------------------
            | 7. Réponse finale
            |--------------------------------------------------------------------------
            */

            return response()->json([
                'message' => 'Contenus et images générés avec succès.',
                'data' => [
                    'success' => true,
                    'request_id' => $requestId,
                    'workspace_id' => $workspace->id,
                    'posts' => $completePosts,
                ],
            ]);
        } catch (ConnectionException $exception) {
            report($exception);

            return response()->json([
                'message' => 'Impossible de contacter le service n8n.',
                'details' => app()->isLocal()
                    ? $exception->getMessage()
                    : null,
            ], 503);
        } catch (RequestException $exception) {
            report($exception);

            return response()->json([
                'message' => 'n8n a retourné une erreur.',
                'details' => app()->isLocal()
                    ? (
                        $exception->response?->json()
                        ?? $exception->getMessage()
                    )
                    : null,
            ], 502);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Une erreur est survenue pendant la génération.',
                'details' => app()->isLocal()
                    ? $exception->getMessage()
                    : null,
            ], 500);
        }
    }
}