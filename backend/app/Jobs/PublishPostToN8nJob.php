<?php

namespace App\Jobs;

use App\Models\Publication;
use App\Models\SocialAccount;
use App\Services\N8nService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class PublishPostToN8nJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $publicationId,
        public int $socialAccountId
    ) {
    }

    public function handle(N8nService $n8nService): void
    {
        $publication = Publication::findOrFail(
            $this->publicationId
        );

        $socialAccount = SocialAccount::findOrFail(
            $this->socialAccountId
        );

        try {
            $accessToken = $socialAccount->access_token;

            if (
                !is_string($accessToken) ||
                trim($accessToken) === ''
            ) {
                throw new \RuntimeException(
                    'Le token du compte social est vide ou invalide.'
                );
            }

            $mediaUrls = is_array($publication->media_urls)
                ? $publication->media_urls
                : [];

            $payload = [
                'publication_id' => $publication->id,
                'workspace_id' => $publication->workspace_id,

                'platform' => $socialAccount->provider,

                'social_account_id' =>
                    $socialAccount->id,

                'provider_user_id' =>
                    $socialAccount->provider_user_id,

                'account_id' =>
                    $socialAccount->provider_user_id,

                'access_token' =>
                    trim($accessToken),

                'caption' =>
                    $publication->body,

                'body' =>
                    $publication->body,

                'title' =>
                    $publication->title,

                'image_url' =>
                    $mediaUrls[0] ?? null,

                'media_urls' =>
                    $mediaUrls,
            ];

            Log::info('Payload envoyé à n8n', [
                'platform' =>
                    $payload['platform'],

                'account_id' =>
                    $payload['account_id'],

                'provider_user_id' =>
                    $payload['provider_user_id'],

                'access_token_length' =>
                    strlen($payload['access_token']),

                'access_token_prefix' =>
                    substr($payload['access_token'], 0, 6),

                'caption_present' =>
                    !empty($payload['caption']),

                'image_url' =>
                    $payload['image_url'],
            ]);

            $result = $n8nService->publishPost(
                $payload
            );

            if (!($result['success'] ?? false)) {
                throw new \RuntimeException(
                    $result['message']
                    ?? 'Le workflow n8n a échoué.'
                );
            }

            $platformPostId =
                $result['platform_post_id']
                ?? $result['instagram_post_id']
                ?? $result['facebook_post_id']
                ?? null;

            $publication->update([
                'status' => 'published',
                'published_at' => now(),

                'platform_post_id' =>
                    $platformPostId,

                'metadata' => array_merge(
                    $publication->metadata ?? [],
                    [
                        'n8n_execution_id' =>
                            $result['execution_id'] ?? null,

                        'publish_response' =>
                            $result,
                    ]
                ),
            ]);
        } catch (\Throwable $exception) {
            $publication->update([
                'status' => 'failed',

                'metadata' => array_merge(
                    $publication->metadata ?? [],
                    [
                        'publish_error' =>
                            $exception->getMessage(),
                    ]
                ),
            ]);

            Log::error(
                'Publication immédiate échouée',
                [
                    'publication_id' =>
                        $publication->id,

                    'platform' =>
                        $socialAccount->provider,

                    'message' =>
                        $exception->getMessage(),
                ]
            );

            throw $exception;
        }
    }
}