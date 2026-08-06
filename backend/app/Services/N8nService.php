<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class N8nService
{
    public function generateContent(array $payload): array
    {
        return $this->callWorkflow(
            config('services.n8n.content_url'),
            $payload
        );
    }

    public function generateImages(array $payload): array
    {
        return $this->callWorkflow(
            config('services.n8n.image_url'),
            $payload
        );
    }

   
    public function improvePost(array $payload): array
    {
        return $this->callWorkflow(
            config('services.n8n.improve_url'),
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

        $authHeaderName = config('services.n8n.auth_header', 'X-N8N-Secret');
        $authHeaderValue = config('services.n8n.auth_value');

        $headers = [];
        if ($authHeaderName && $authHeaderValue) {
            $headers[$authHeaderName] = $authHeaderValue;
        }

        $response = Http::acceptJson()
            ->asJson()
            ->withHeaders($headers)
            ->connectTimeout(15)
            ->timeout(240)
            ->post($url, $payload);

        $response->throw();

        $rawBody = trim($response->body());

        // n8n Respond-to-Webhook node can return an empty body on success (no output node).
        // Treat empty body as a successful completion with no data to merge.
        if ($rawBody === '') {
            \Illuminate\Support\Facades\Log::info('N8nService: n8n returned empty body (treated as success)', [
                'url'    => $url,
                'status' => $response->status(),
            ]);
            return [];
        }

        \Illuminate\Support\Facades\Log::info('N8nService: raw n8n response', [
            'url'      => $url,
            'status'   => $response->status(),
            'raw_body' => mb_substr($rawBody, 0, 1000),
        ]);

        $data = $response->json();

        // If JSON decode failed, try stripping markdown code blocks
        if (!is_array($data)) {
            $cleanBody = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $rawBody);
            $data = json_decode(trim($cleanBody), true);
        }

        // Only attempt to unwrap nested LLM text if the response does NOT already
        // contain known top-level content keys. Unwrapping when those keys exist
        // would discard the actual improved content returned by n8n.
        $hasDirectContentKeys = is_array($data) && (
            isset($data['improved_content']) ||
            isset($data['content'])          ||
            isset($data['caption'])          ||
            isset($data['posts'])            ||
            isset($data['title'])
        );

        if (is_array($data) && !$hasDirectContentKeys) {
            $nestedText = null;
            if (isset($data['content']['parts'][0]['text'])) {
                $nestedText = $data['content']['parts'][0]['text'];
            } elseif (isset($data['text']) && is_string($data['text'])) {
                $nestedText = $data['text'];
            } elseif (isset($data['output']) && is_string($data['output'])) {
                $nestedText = $data['output'];
            } elseif (isset($data['response']) && is_string($data['response'])) {
                $nestedText = $data['response'];
            }

            if ($nestedText) {
                $cleanedNested = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($nestedText));
                $decodedNested = json_decode($cleanedNested, true);
                if (is_array($decodedNested)) {
                    $data = $decodedNested;
                }
            }
        }

        // If n8n returns an indexed array of items, wrap in 'posts' or unwrap to first item.
        if (is_array($data) && isset($data[0]) && is_array($data[0])) {
            if (
                isset($data[0]['title'])           ||
                isset($data[0]['post_id'])          ||
                isset($data[0]['content'])          ||
                isset($data[0]['caption'])          ||
                isset($data[0]['improved_content'])
            ) {
                $data = ['posts' => $data];
            } else {
                $data = $data[0];
            }
        }

        if (!is_array($data)) {
            \Illuminate\Support\Facades\Log::error('N8nService: Invalid JSON from n8n', ['raw_body' => $rawBody]);
            throw new RuntimeException(
                'La réponse de n8n n’est pas un JSON valide.'
            );
        }

        return $data;
    }

public function publishPost(array $payload): array
{
    $url = config('services.n8n.publish_url');

    if (!$url) {
        throw new \RuntimeException(
            'Le webhook n8n de publication n’est pas configuré.'
        );
    }

    $headerName = config(
        'services.n8n.auth_header',
        'X-SocialLink-Secret'
    );

    $headerValue = config('services.n8n.auth_value');

    $headers = [
        'Accept' => 'application/json',
    ];

    if ($headerValue) {
        $headers[$headerName] = $headerValue;
    }

    $response = Http::timeout(120)
        ->withHeaders($headers)
        ->post($url, $payload);

    if ($response->failed()) {
        Log::error('n8n publish webhook failed', [
            'status' => $response->status(),
            'response' => $response->json(),
        ]);

        throw new \RuntimeException(
            $response->json('message')
            ?? 'Le workflow n8n de publication a échoué.'
        );
    }

    return $response->json() ?? [
        'success' => true,
    ];
}
}