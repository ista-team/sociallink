<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Publication;
use App\Models\Workspace;
use Illuminate\Http\Request;

class PublicationController extends Controller
{
    /**
     * Lister les publications d'un workspace.
     */
    public function index(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publications = $workspace->publications()
            ->with(['socialAccount', 'contentStrategy', 'scheduledPost'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($publications);
    }

    /**
     * Créer une publication.
     */
    public function store(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'social_account_id'   => ['nullable', 'integer', 'exists:social_accounts,id'],
            'content_strategy_id' => ['nullable', 'integer', 'exists:content_strategies,id'],
            'title'               => ['nullable', 'string', 'max:255'],
            'body'                => ['required', 'string'],
            'media_urls'          => ['nullable', 'array'],
            'media_urls.*'        => ['url'],
            'platform'            => ['nullable', 'string'],
            // Fix #9: on creation, only 'draft' is allowed.
            // Status transitions (scheduled, published, failed) are managed
            // exclusively by the scheduling workflow and n8n webhook callback.
            'status'              => ['nullable', 'string', 'in:draft'],
            'ai_generated'        => ['nullable', 'boolean'],
            'ai_prompt'           => ['nullable', 'string'],
            'metadata'            => ['nullable', 'array'],
        ]);

        $publication = $workspace->publications()->create($validated);

        return response()->json([
            'message'     => 'Publication créée avec succès',
            'publication' => $publication->load(['socialAccount', 'contentStrategy']),
        ], 201);
    }

    /**
     * Afficher une publication.
     */
    public function show(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()
            ->with(['socialAccount', 'contentStrategy', 'scheduledPost'])
            ->findOrFail($id);

        return response()->json($publication);
    }

    /**
     * Mettre à jour une publication.
     */
    public function update(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()->findOrFail($id);

        $validated = $request->validate([
            'social_account_id'   => ['nullable', 'integer', 'exists:social_accounts,id'],
            'content_strategy_id' => ['nullable', 'integer', 'exists:content_strategies,id'],
            'title'               => ['nullable', 'string', 'max:255'],
            'body'                => ['required', 'string'],
            'media_urls'          => ['nullable', 'array'],
            'media_urls.*'        => ['url'],
            'platform'            => ['nullable', 'string'],
            'status'              => ['nullable', 'string', 'in:draft,scheduled,published,failed'],
            'metadata'            => ['nullable', 'array'],
        ]);

        $publication->update($validated);

        return response()->json([
            'message'     => 'Publication mise à jour avec succès',
            'publication' => $publication->load(['socialAccount', 'contentStrategy']),
        ]);
    }

    /**
     * Supprimer une publication.
     */
    public function destroy(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $publication = $workspace->publications()->findOrFail($id);
        $publication->delete();

        return response()->json(['message' => 'Publication supprimée avec succès']);
    }
}
