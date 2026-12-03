<?php

namespace App\Jobs;

use App\Models\ScheduledPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DispatchToN8nJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 30;

    public function __construct(
        public ScheduledPost $scheduledPost
    ) {
    }

    public function handle(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Recharger les relations
        |--------------------------------------------------------------------------
        */

        $this->scheduledPost->refresh();

        $this->scheduledPost->load([
            'publication',
            'socialAccount',
        ]);

        $publication = $this->scheduledPost->publication;
        $socialAccount = $this->scheduledPost->socialAccount;

        /*
        |--------------------------------------------------------------------------
        | Vérifications
        |--------------------------------------------------------------------------
        */

        if (!$publication) {
            throw new RuntimeException(
                'La publication associée est introuvable.'
            );
        }

        if (!$socialAccount) {
            throw new RuntimeException(
                'Le compte social associé est introuvable.'
            );
        }

        if (
            !is_string($socialAccount->access_token)
            || trim($socialAccount->access_token) === ''
        ) {
            throw new RuntimeException(
                'Le compte social ne possède pas de token valide.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Vérifier la plateforme
        |--------------------------------------------------------------------------
        */

        $provider = strtolower(
            trim((string) $socialAccount->provider)
        );

        if (
            !in_array(
                $provider,
                ['facebook', 'instagram'],
                true
            )
        ) {
            throw new RuntimeException(
                "La plateforme {$provider} n'est pas prise en charge."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Passer la publication en cours de publication
        |--------------------------------------------------------------------------
        */

        $publication->update([
            'social_account_id' => $socialAccount->id,
            'platform' => $provider,
            'status' => 'publishing',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Marquer le ScheduledPost comme envoyé
        |--------------------------------------------------------------------------
        */

        $this->scheduledPost->update([
            'status' => 'dispatched',
            'error_message' => null,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Utiliser EXACTEMENT le même job que Publish Now
        |--------------------------------------------------------------------------
        */

        PublishPostToN8nJob::dispatch(
            $publication->id,
            $socialAccount->id
        );

        Log::info(
            'Publication programmée envoyée vers PublishPostToN8nJob',
            [
                'scheduled_post_id' =>
                    $this->scheduledPost->id,

                'publication_id' =>
                    $publication->id,

                'social_account_id' =>
                    $socialAccount->id,

                'platform' =>
                    $provider,
            ]
        );
    }

    /**
     * Appelé après l'échec définitif du job.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error(
            'Échec du dispatch de la publication programmée',
            [
                'scheduled_post_id' =>
                    $this->scheduledPost->id,

                'error' =>
                    $exception->getMessage(),
            ]
        );

        $this->scheduledPost->update([
            'status' => 'failed',
            'error_message' => $exception->getMessage(),
            'retry_count' => $this->attempts(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Mettre également la publication en failed
        |--------------------------------------------------------------------------
        */

        $this->scheduledPost
            ->publication()
            ->update([
                'status' => 'failed',
            ]);
    }
}