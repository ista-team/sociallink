<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentStrategy;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ContentStrategyController extends Controller
{
    /**
     * Lister les stratégies de contenu d'un workspace.
     */
    public function index(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        return response()->json($workspace->contentStrategies);
    }

    /**
     * Générer une stratégie de contenu via le Webhook n8n AI.
     */
    public function generate(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->with('brandProfile')
            ->findOrFail($workspaceId);

        // Validate that a Brand Profile exists and has been configured/generated
        $brandProfile = $workspace->brandProfile;
        if (!$brandProfile || empty($brandProfile->ai_summary) || empty($brandProfile->brand_tone)) {
            return response()->json([
                'message' => 'Please configure your Brand Profile first. Complete the website scraping or setup voice & tone details before generating a strategy.'
            ], 422);
        }

        // 1. القراءة من Config
        $webhookUrl = config('services.n8n.strategy_url');

        if (!$webhookUrl) {
            return response()->json([
                'message' => 'N8N Content Strategy Webhook URL is not configured.'
            ], 500);
        }

        try {
            $authHeaderName = config('services.n8n.auth_header', 'X-N8N-Secret');
            $authHeaderValue = config('services.n8n.auth_value');
    
            $headers = [];
            if ($authHeaderName && $authHeaderValue) {
                $headers[$authHeaderName] = $authHeaderValue;
            }

            // 2. إرسال الطلب لـ n8n
            $response = Http::timeout(120)->withHeaders($headers)->post($webhookUrl, [
                'workspace_id'      => $workspace->id,
                'workspace_name'    => $workspace->name,
                'brand_profile'     => $workspace->brandProfile,
                'target_period'     => $request->input('target_period', '30 days'),
                // Extra user preferences from frontend
                'name'              => $request->input('name'),
                'posting_frequency' => $request->input('posting_frequency'),
                'objectives'        => $request->input('objectives'),
                'platforms'         => $request->input('platforms'),
                'content_pillars'   => $request->input('content_pillars'),
                'hashtags'          => $request->input('hashtags'),
                'notes'             => $request->input('notes'),
            ]);

            if ($response->failed()) {
                Log::error('ContentStrategy n8n webhook failed', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);

                return response()->json([
                    'message' => 'Failed to generate content strategy from n8n.'
                ], 502);
            }

            // 3. تنقية الـ JSON وتنظيفه
            $rawBody = trim($response->body());
            Log::info('n8n raw response:', ['response' => $rawBody]);

            $generated = null;
            // Decode directly using json_decode first
            $decoded = json_decode($rawBody, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $generated = $decoded;
            } else {
                // If it failed, try stripping markdown code block wrappers
                $cleanJson = preg_replace('/^```json\s*|\s*```$/i', '', $rawBody);
                $decoded = json_decode($cleanJson, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $generated = $decoded;
                }
            }

            // Extract nested JSON if returned inside a text/output or content.parts[0].text field from the LLM
            if (is_array($generated)) {
                $nestedJson = null;
                if (isset($generated['content']['parts'][0]['text']) && is_string($generated['content']['parts'][0]['text'])) {
                    $nestedJson = $generated['content']['parts'][0]['text'];
                } elseif (isset($generated['text']) && is_string($generated['text'])) {
                    $nestedJson = $generated['text'];
                } elseif (isset($generated['output']) && is_string($generated['output'])) {
                    $nestedJson = $generated['output'];
                }
                if ($nestedJson) {
                    $cleanedNested = preg_replace('/^```json\s*|\s*```$/i', '', trim($nestedJson));
                    $decodedNested = json_decode($cleanedNested, true);
                    if (is_array($decodedNested)) {
                        $generated = $decodedNested;
                    }
                }
            }

            // If n8n returns a list of items (standard n8n format), extract the first item
            if (is_array($generated) && isset($generated[0]) && is_array($generated[0])) {
                $generated = $generated[0];
            }

            if (!is_array($generated)) {
                Log::warning('ContentStrategy: Invalid JSON from n8n', ['raw_body' => $rawBody]);
                return response()->json([
                    'message' => 'AI generation returned invalid data. Please try again.'
                ], 422);
            }

            // Map variables with safe defaults and fallback strategies
            $name = $request->input('name') 
                ?? $generated['name'] 
                ?? null;
            if (empty($name)) {
                $name = $workspace->name . ' Strategy ' . now()->format('Y-m-d');
            }

            $pillars = $request->input('content_pillars') 
                ?? $generated['content_pillars'] 
                ?? [];
            if (empty($pillars) && !empty($generated['strategy_items'])) {
                foreach ($generated['strategy_items'] as $item) {
                    if (!empty($item['title'])) {
                        $pillars[] = $item['title'];
                    }
                }
                $pillars = array_slice(array_unique($pillars), 0, 8);
            }

            $postingFrequency = $request->input('posting_frequency') 
                ?? $generated['posting_frequency'] 
                ?? null;
            if (empty($postingFrequency) && !empty($generated['strategy_items'])) {
                $count = count($generated['strategy_items']);
                $postingFrequency = "{$count} posts plan";
            }
            $postingFrequency = $postingFrequency ?? 'Weekly';

            $platforms = $request->input('platforms') 
                ?? $generated['platforms'] 
                ?? [];
            if (empty($platforms) && !empty($generated['strategy_items'])) {
                foreach ($generated['strategy_items'] as $item) {
                    if (!empty($item['suggested_platform'])) {
                        $parts = explode('/', $item['suggested_platform']);
                        foreach ($parts as $p) {
                            $pClean = strtolower(trim($p));
                            if (in_array($pClean, ['facebook', 'instagram', 'linkedin', 'x', 'tiktok'])) {
                                $platforms[] = $pClean;
                            }
                        }
                    }
                }
                $platforms = array_values(array_unique($platforms));
            }
            if (empty($platforms)) {
                $platforms = ['instagram', 'linkedin'];
            }

            $objectives = $request->input('objectives') 
                ?? $generated['objectives'] 
                ?? null;
            if (empty($objectives) && !empty($generated['strategy_items'])) {
                $goals = [];
                foreach ($generated['strategy_items'] as $item) {
                    if (!empty($item['goal'])) {
                        $goals[] = trim($item['goal']);
                    }
                }
                $objectives = 'Goals: ' . implode(', ', array_unique($goals));
            }
            $objectives = $objectives ?? 'Drive brand engagement and awareness.';

            $notes = $request->input('notes') 
                ?? $generated['notes'] 
                ?? null;
            if (empty($notes) && !empty($generated['strategy_items'])) {
                $notesList = [];
                foreach ($generated['strategy_items'] as $item) {
                    $week = isset($item['week_number']) ? "Week {$item['week_number']}" : "Post";
                    $title = $item['title'] ?? 'Untitled';
                    $desc = $item['description'] ?? '';
                    $goal = $item['goal'] ?? '';
                    $plat = $item['suggested_platform'] ?? '';
                    $notesList[] = "• [{$week} - {$plat}] {$title} ({$goal}): {$desc}";
                }
                $notes = implode("\n", $notesList);
            }

            $contentTypes = $request->input('content_types') 
                ?? $generated['content_types'] 
                ?? ['reels', 'carousel'];

            $hashtags = $request->input('hashtags') 
                ?? $generated['hashtags'] 
                ?? [];

            // 4. تسجيل أو تحديث الاستراتيجية فـ الداتابيز
            $strategy = \Illuminate\Support\Facades\DB::transaction(function () use ($workspace, $name, $objectives, $pillars, $postingFrequency, $platforms, $contentTypes, $hashtags, $notes) {
                // If we want this to be the active one, we should probably set others to inactive? 
                // We're using updateOrCreate which might not deactivate others.
                $workspace->contentStrategies()->update(['is_active' => false]);
                
                return $workspace->contentStrategies()->updateOrCreate(
                    ['workspace_id' => $workspace->id, 'name' => $name], // Use name as well for uniqueness in creation, or we might override an existing one unexpectedly. But wait, if name is dynamic, updateOrCreate will always create new unless name matches.
                    [
                        'objectives'        => $objectives,
                        'content_pillars'   => $pillars,
                        'posting_frequency' => $postingFrequency,
                        'platforms'         => $platforms,
                        'content_types'     => $contentTypes,
                        'hashtags'          => $hashtags,
                        'notes'             => $notes,
                        'is_active'         => true,
                    ]
                );
            });

            return response()->json([
                'message'          => 'Content strategy generated successfully',
                'content_strategy' => $strategy,
            ], 200);

        } catch (\Exception $e) {
            Log::error('ContentStrategy Generation Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'An error occurred during generation: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Créer une stratégie de contenu manuellement.
     */
    public function store(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'name'              => ['required', 'string', 'max:255'],
            'objectives'        => ['nullable', 'string'],
            'content_pillars'   => ['nullable', 'array'],
            'posting_frequency' => ['nullable', 'string', 'max:100'],
            'platforms'         => ['nullable', 'array'],
            'content_types'     => ['nullable', 'array'],
            'hashtags'          => ['nullable', 'array'],
            'notes'             => ['nullable', 'string'],
            'is_active'         => ['nullable', 'boolean'],
        ]);

        $strategy = $workspace->contentStrategies()->create($validated);

        return response()->json([
            'message'          => 'Stratégie de contenu créée avec succès',
            'content_strategy' => $strategy,
        ], 201);
    }

    /**
     * Afficher une stratégie de contenu.
     */
    public function show(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $strategy = $workspace->contentStrategies()->findOrFail($id);

        return response()->json($strategy);
    }

    /**
     * Mettre à jour une stratégie de contenu.
     */
    public function update(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $strategy = $workspace->contentStrategies()->findOrFail($id);

        $validated = $request->validate([
            'name'              => ['required', 'string', 'max:255'],
            'objectives'        => ['nullable', 'string'],
            'content_pillars'   => ['nullable', 'array'],
            'posting_frequency' => ['nullable', 'string', 'max:100'],
            'platforms'         => ['nullable', 'array'],
            'content_types'     => ['nullable', 'array'],
            'hashtags'          => ['nullable', 'array'],
            'notes'             => ['nullable', 'string'],
            'is_active'         => ['nullable', 'boolean'],
        ]);

        $strategy->update($validated);

        return response()->json([
            'message'          => 'Stratégie de contenu mise à jour avec succès',
            'content_strategy' => $strategy,
        ]);
    }

    /**
     * Supprimer une stratégie de contenu.
     */
    public function destroy(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $strategy = $workspace->contentStrategies()->findOrFail($id);
        $strategy->delete();

        return response()->json(['message' => 'Stratégie de contenu supprimée avec succès']);
    }
}