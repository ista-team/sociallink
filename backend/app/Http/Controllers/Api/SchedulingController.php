<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\DispatchToN8nJob;
use App\Models\ScheduledPost;
use App\Models\Workspace;
use Illuminate\Http\Request;

class SchedulingController extends Controller
{
    /**
     * Lister les posts planifiés d'un workspace.
     */
    public function index(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $scheduled = $workspace->scheduledPosts()
            ->with(['publication', 'socialAccount'])
            ->orderBy('scheduled_at', 'asc')
            ->paginate(20);

        return response()->json($scheduled);
    }

    /**
     * Planifier une publication.
     */
    public function store(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            // Fix #6: social_account_id is required — n8n needs a platform + token
            'publication_id'    => ['required', 'integer', 'exists:publications,id'],
            'social_account_id' => ['required', 'integer', 'exists:social_accounts,id'],
            'scheduled_at'      => ['required', 'date', 'after:now'],
        ]);

        // Ensure the publication belongs to this workspace
        $publication = $workspace->publications()->findOrFail($validated['publication_id']);

        // Prevent double-scheduling an already-scheduled publication
        if ($publication->status === 'scheduled') {
            return response()->json([
                'message' => 'Cette publication est déjà planifiée.',
            ], 422);
        }

        $scheduledPost = ScheduledPost::create([
            'workspace_id'      => $workspace->id,
            'publication_id'    => $publication->id,
            'social_account_id' => $validated['social_account_id'],
            'scheduled_at'      => $validated['scheduled_at'],
            'status'            => 'pending',
        ]);

        // Update publication status
        $publication->update(['status' => 'scheduled']);

        // Fix #1: Dispatch via a queued Job instead of a synchronous HTTP call.
        // The job runs at 'scheduled_at' time so n8n is only triggered when the
        // post is actually due — not immediately at scheduling time.
        DispatchToN8nJob::dispatch($scheduledPost)->delay($scheduledPost->scheduled_at);

        return response()->json([
            'message'        => 'Publication planifiée avec succès',
            'scheduled_post' => $scheduledPost->load(['publication', 'socialAccount']),
        ], 201);
    }

    /**
     * Afficher un post planifié.
     */
    public function show(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $scheduledPost = $workspace->scheduledPosts()
            ->with(['publication', 'socialAccount'])
            ->findOrFail($id);

        return response()->json($scheduledPost);
    }

    /**
     * Replanifier un post (changer la date).
     */
    public function update(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $scheduledPost = $workspace->scheduledPosts()->findOrFail($id);

        if (!in_array($scheduledPost->status, ['pending', 'failed'])) {
            return response()->json([
                'message' => 'Seuls les posts en attente ou en échec peuvent être replanifiés.',
            ], 422);
        }

        $validated = $request->validate([
            'scheduled_at'      => ['required', 'date', 'after:now'],
            'social_account_id' => ['required', 'integer', 'exists:social_accounts,id'],
        ]);

        $scheduledPost->update([
            'scheduled_at'      => $validated['scheduled_at'],
            'social_account_id' => $validated['social_account_id'],
            'status'            => 'pending',
            'error_message'     => null,
            'retry_count'       => 0,
            'n8n_execution_id'  => null,
        ]);

        // Re-dispatch with new schedule time
        DispatchToN8nJob::dispatch($scheduledPost)->delay($scheduledPost->scheduled_at);

        return response()->json([
            'message'        => 'Post replanifié avec succès',
            'scheduled_post' => $scheduledPost->load(['publication', 'socialAccount']),
        ]);
    }

    /**
     * Annuler un post planifié.
     */
    public function destroy(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $scheduledPost = $workspace->scheduledPosts()->findOrFail($id);

        if ($scheduledPost->status === 'published') {
            return response()->json([
                'message' => 'Un post déjà publié ne peut pas être annulé.',
            ], 422);
        }

        $scheduledPost->update(['status' => 'cancelled']);

        // Revert publication status to draft
        if ($scheduledPost->publication) {
            $scheduledPost->publication->update(['status' => 'draft']);
        }

        return response()->json(['message' => 'Post planifié annulé avec succès']);
    }
}
