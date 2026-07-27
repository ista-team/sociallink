<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BrandProfileController extends Controller
{
    /**
     * Show the brand profile for a workspace.
     * Returns 200 with { brand_profile } or 404 with { brand_profile: null }.
     * Automatically triggers generation if none exists and a website URL is available.
     *
     * GET /workspaces/{workspaceId}/brand-profile
     */
    public function show(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $profile = $workspace->brandProfile;

        if (!$profile) {
            // Find a website URL in the workspace context (description or name)
            $websiteUrl = $this->extractWebsiteUrl($workspace);

            if ($websiteUrl) {
                try {
                    $profile = $this->executeGeneration($workspace, $websiteUrl);
                    return response()->json([
                        'brand_profile' => $profile,
                    ], 200);
                } catch (\Exception $e) {
                    Log::error('Auto brand profile generation failed: ' . $e->getMessage());
                }
            }

            // Return a well-structured empty model with defaults instead of null or error
            return response()->json([
                'brand_profile' => [
                    'id'                => null,
                    'workspace_id'      => $workspace->id,
                    'brand_name'        => $workspace->name,
                    'industry'          => null,
                    'website'           => $websiteUrl,
                    'products_services' => null,
                    'target_audience'   => null,
                    'brand_tone'        => null,
                    'language'          => null,
                    'country'           => null,
                    'brand_colors'      => [],
                    'logo_url'          => null,
                    'ai_summary'        => null,
                ]
            ], 200);
        }

        return response()->json([
            'brand_profile' => $profile,
        ], 200);
    }

    /**
     * Auto-generate a brand profile via n8n and persist the result.
     *
     * POST /workspaces/{workspaceId}/brand-profile/generate
     *
     * Accepts optional body: { website_url?: string }
     */
    public function generate(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'website_url' => ['nullable', 'url', 'max:255'],
        ]);

        // Resolve the website to scrape
        $websiteUrl = $validated['website_url'] ?? $this->extractWebsiteUrl($workspace);

        try {
            $profile = $this->executeGeneration($workspace, $websiteUrl);
            return response()->json([
                'message'       => 'Brand profile generated and saved successfully.',
                'brand_profile' => $profile,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Helper to extract a website URL from workspace description or name.
     */
    private function extractWebsiteUrl(Workspace $workspace): ?string
    {
        $websiteUrl = null;

        // 1. Check if description is a valid URL
        if ($workspace->description && filter_var($workspace->description, FILTER_VALIDATE_URL)) {
            $websiteUrl = $workspace->description;
        } 
        // 2. Check if description contains a URL
        elseif ($workspace->description && preg_match('/https?:\/\/[^\s]+/', $workspace->description, $matches)) {
            $websiteUrl = $matches[0];
        } 
        // 3. Check if workspace name is a domain (e.g. example.com or www.example.com)
        elseif ($workspace->name && preg_match('/^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', trim($workspace->name))) {
            $websiteUrl = 'https://' . trim($workspace->name);
        }

        return $websiteUrl;
    }

    /**
     * Execute the webhook API call to n8n and save/upsert the profile in DB.
     */
    private function executeGeneration(Workspace $workspace, ?string $websiteUrl): \App\Models\BrandProfile
    {
        if (empty($websiteUrl)) {
            Log::warning('BrandProfileController: websiteUrl is null or empty.', [
                'workspace_id' => $workspace->id
            ]);
            throw new \Exception('A valid website URL is required for AI brand profile generation.');
        }

        $webhookUrl = config('services.n8n.brand_url');

        if (!$webhookUrl) {
            Log::critical('BrandProfileController: N8N_BRAND_PROFILE_WEBHOOK_URL is not configured.');
            throw new \Exception('The AI generation service is not configured. Please contact support.');
        }

        $payload = [
            'workspace_id'   => $workspace->id,
            'workspace_name' => $workspace->name,
            'website_url'    => $websiteUrl,
            'website'        => $websiteUrl,
        ];

        Log::info('BrandProfileController: Calling n8n brand profile webhook.', [
            'workspace_id' => $workspace->id,
            'website_url'  => $websiteUrl,
        ]);

        $authHeaderName = config('services.n8n.auth_header', 'X-N8N-Secret');
        $authHeaderValue = config('services.n8n.auth_value');
        $headers = [];
        if ($authHeaderName && $authHeaderValue) {
            $headers[$authHeaderName] = $authHeaderValue;
        }

        // Scrape and analyze website (timeout 120s since scraping/AI analysis takes time)
        $response = Http::timeout(120)->withHeaders($headers)->post($webhookUrl, $payload);

        if ($response->failed()) {
            Log::error('BrandProfileController: n8n brand profile webhook failed.', [
                'workspace_id' => $workspace->id,
                'status'       => $response->status(),
                'body'         => $response->body(),
            ]);
            throw new \Exception('AI brand profile generation failed. Please check the website URL and try again.');
        }

        $body = trim($response->body());
        $generated = null;

        // Try to decode as JSON directly first
        if (!empty($body)) {
            $generated = json_decode($body, true);
        }

        // If JSON decode failed, check for markdown code blocks (e.g. ```json ... ```)
        if (is_null($generated) && !empty($body)) {
            $cleanedBody = $body;
            if (strpos($cleanedBody, '```json') !== false) {
                $cleanedBody = preg_replace('/^```json\s*/i', '', $cleanedBody);
                $cleanedBody = preg_replace('/\s*```$/', '', $cleanedBody);
                $cleanedBody = trim($cleanedBody);
            } elseif (strpos($cleanedBody, '```') !== false) {
                $cleanedBody = preg_replace('/^```\s*/', '', $cleanedBody);
                $cleanedBody = preg_replace('/\s*```$/', '', $cleanedBody);
                $cleanedBody = trim($cleanedBody);
            }
            $generated = json_decode($cleanedBody, true);
        }

        // If we have an array, check if the LLM output is nested inside a property
        if (is_array($generated)) {
            $nestedJson = null;
            if (isset($generated['text']) && is_string($generated['text'])) {
                $nestedJson = $generated['text'];
            } elseif (isset($generated['output']) && is_string($generated['output'])) {
                $nestedJson = $generated['output'];
            } elseif (isset($generated['response']) && is_string($generated['response'])) {
                $nestedJson = $generated['response'];
            } elseif (isset($generated['content']) && is_string($generated['content'])) {
                $nestedJson = $generated['content'];
            }

            if ($nestedJson) {
                $nestedJson = trim($nestedJson);
                if (strpos($nestedJson, '```json') !== false) {
                    $nestedJson = preg_replace('/^```json\s*/i', '', $nestedJson);
                    $nestedJson = preg_replace('/\s*```$/', '', $nestedJson);
                    $nestedJson = trim($nestedJson);
                }
                $decodedNested = json_decode($nestedJson, true);
                if (is_array($decodedNested)) {
                    $generated = $decodedNested;
                }
            }
        }

        // If n8n returns a list of items (standard n8n format), extract the first item
        if (is_array($generated) && isset($generated[0]) && is_array($generated[0])) {
            $generated = $generated[0];
        }

        // Normalize brand_colors to always be a clean array of hex strings
        if (is_array($generated) && isset($generated['brand_colors'])) {
            if (is_string($generated['brand_colors'])) {
                $colorsDecoded = json_decode($generated['brand_colors'], true);
                if (is_array($colorsDecoded)) {
                    $generated['brand_colors'] = $colorsDecoded;
                } else {
                    $generated['brand_colors'] = array_map('trim', explode(',', $generated['brand_colors']));
                }
            }
            if (is_array($generated['brand_colors'])) {
                $generated['brand_colors'] = array_values(array_filter($generated['brand_colors'], function($c) {
                    return is_string($c) && preg_match('/^#[0-9a-fA-F]{3,8}$/', trim($c));
                }));
            } else {
                $generated['brand_colors'] = null;
            }
        }

        // Log the parsed data for debugging key names
        Log::info('BrandProfileController: parsed n8n data.', [
            'workspace_id' => $workspace->id,
            'generated'    => $generated,
        ]);

        // Add parsing fallback: if brand_name is missing or invalid, try to use workspace name as fallback
        if (!is_array($generated) || empty($generated)) {
            Log::warning('BrandProfileController: n8n returned empty or invalid JSON.', [
                'workspace_id' => $workspace->id,
                'raw_body'     => $body,
            ]);
            throw new \Exception('AI generation returned invalid or empty JSON response. Please check n8n workflow output format.');
        }

        // If brand_name is empty, fallback to workspace name so we don't throw an exception
        if (empty($generated['brand_name'])) {
            Log::info('BrandProfileController: brand_name is missing in n8n response, falling back to workspace name.', [
                'workspace_id'   => $workspace->id,
                'workspace_name' => $workspace->name
            ]);
            $generated['brand_name'] = $workspace->name;
        }

        // Upsert the profile in DB
        return $workspace->brandProfile()->updateOrCreate(
            ['workspace_id' => $workspace->id],
            [
                'brand_name'        => $generated['brand_name']        ?? $workspace->name,
                'industry'          => $generated['industry']          ?? null,
                'website'           => $generated['website']           ?? $websiteUrl,
                'products_services' => $generated['products_services'] ?? null,
                'target_audience'   => $generated['target_audience']   ?? null,
                'brand_tone'        => $generated['brand_tone']        ?? null,
                'language'          => $generated['language']          ?? null,
                'country'           => $generated['country']           ?? null,
                'brand_colors'      => $generated['brand_colors']      ?? null,
                'logo_url'          => $generated['logo_url']          ?? null,
                'ai_summary'        => $generated['ai_summary']        ?? null,
            ]
        );
    }

    /**
     * Manually create or update the brand profile (upsert).
     *
     * POST/PUT /workspaces/{workspaceId}/brand-profile
     */
    public function upsert(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'brand_name'        => ['required', 'string', 'max:255'],
            'industry'          => ['nullable', 'string', 'max:255'],
            'website'           => ['nullable', 'url', 'max:255'],
            'products_services' => ['nullable', 'string'],
            'target_audience'   => ['nullable', 'string'],
            'brand_tone'        => ['nullable', 'string', 'max:100'],
            'language'          => ['nullable', 'string', 'max:10'],
            'country'           => ['nullable', 'string', 'max:100'],
            'brand_colors'      => ['nullable', 'array'],
            'logo_url'          => ['nullable', 'url', 'max:255'],
            'ai_summary'        => ['nullable', 'string'],
        ]);

        $profile = $workspace->brandProfile()->updateOrCreate(
            ['workspace_id' => $workspace->id],
            $validated
        );

        return response()->json([
            'message'       => 'Brand profile saved successfully.',
            'brand_profile' => $profile,
        ], 200);
    }

    /**
     * Delete the brand profile for a workspace.
     *
     * DELETE /workspaces/{workspaceId}/brand-profile
     */
    public function destroy(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $profile = $workspace->brandProfile;

        if (!$profile) {
            return response()->json(['message' => 'No brand profile found.'], 404);
        }

        $profile->delete();

        return response()->json(['message' => 'Brand profile deleted successfully.']);
    }
}
