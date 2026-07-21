<?php

namespace App\Jobs;

use App\Models\ScheduledPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DispatchToN8nJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * Number of seconds to wait before retrying the job.
     */
    public int $backoff = 60;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 30;

    public function __construct(public ScheduledPost $scheduledPost) {}

    /**
     * Execute the job: send the scheduled post payload to n8n.
     */
    public function handle(): void
    {
        $n8nWebhookUrl = config('services.n8n.webhook_url');

        if (!$n8nWebhookUrl) {
            Log::critical('DispatchToN8nJob: N8N_WEBHOOK_URL is not configured.');
            $this->fail('N8N_WEBHOOK_URL is not configured.');
            return;
        }

        // Reload with relations to ensure fresh data
        $this->scheduledPost->load(['publication', 'socialAccount']);

        $account     = $this->scheduledPost->socialAccount;
        $publication = $this->scheduledPost->publication;

        // access_token is in $hidden — use getRawOriginal() to retrieve the
        // raw (or encrypted-then-decrypted) value for internal n8n use only.
        $accessToken = $account?->access_token; // cast handles decryption if encrypted

        $payload = [
            'scheduled_post_id' => $this->scheduledPost->id,
            'scheduled_at'      => $this->scheduledPost->scheduled_at->toISOString(),
            'platform'          => $account?->platform,
            'account_id'        => $account?->account_id,
            'access_token'      => $accessToken,   // ← required for n8n to publish
            'content'           => $publication?->body,
            'title'             => $publication?->title,
            'media_urls'        => $publication?->media_urls ?? [],
        ];

        $response = Http::timeout(30)->post($n8nWebhookUrl . '/schedule-post', $payload);

        if ($response->successful()) {
            $updateData = ['status' => 'dispatched'];

            if (isset($response->json()['execution_id'])) {
                $updateData['n8n_execution_id'] = $response->json()['execution_id'];
            }

            $this->scheduledPost->update($updateData);

            Log::info('DispatchToN8nJob: Post dispatched to n8n.', [
                'scheduled_post_id' => $this->scheduledPost->id,
            ]);
        } else {
            // Non-2xx response — throw so the job retries
            throw new \RuntimeException(
                'n8n returned HTTP ' . $response->status() . ': ' . $response->body()
            );
        }
    }

    /**
     * Handle a job failure after all retries are exhausted.
     */
    public function failed(\Throwable $e): void
    {
        Log::error('DispatchToN8nJob: All retries exhausted.', [
            'scheduled_post_id' => $this->scheduledPost->id,
            'error'             => $e->getMessage(),
        ]);

        $this->scheduledPost->update([
            'status'        => 'failed',
            'error_message' => $e->getMessage(),
            'retry_count'   => $this->attempts(),
        ]);
    }
    
}
