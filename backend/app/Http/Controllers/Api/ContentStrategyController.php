<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentStrategy;
use App\Models\Workspace;
use Illuminate\Http\Request;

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
     * Créer une stratégie de contenu.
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
