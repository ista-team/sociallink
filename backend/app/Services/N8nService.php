<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class N8nService
{
    public function generateContent(array $payload): array
    {
        return $this->callWorkflow(
            config('services.n8n.webhook_url'),
            $payload
        );
    }

    public function generateImages(array $payload): array
    {
        return $this->callWorkflow(
            config('services.n8n.image_webhook_url'),
            $payload
        );
    }

    private function callWorkflow(?string $url, array $payload): array
    {
        if (!$url) {
            throw new RuntimeException(
                'L’URL du workflow n8n n’est pas configurée.'
            );
        }

        $response = Http::acceptJson()
            ->asJson()
            ->withHeaders([
                'X-SocialLink-Secret' =>
                    config('services.n8n.webhook_secret'),
            ])
            ->connectTimeout(15)
            ->timeout(240)
            ->post($url, $payload);

        $response->throw();

        $data = $response->json();

        if (!is_array($data)) {
            throw new RuntimeException(
                'La réponse de n8n n’est pas un JSON valide.'
            );
        }

        return $data;
    }
}