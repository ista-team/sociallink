<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
            'publication_id' => [
                'required',
                'integer',
                'exists:publications,id',
            ],

            'social_account_id' => [
                'required',
                'integer',
                'exists:social_accounts,id',
            ],

            'scheduled_at' => [
                'required',
                'date',
                'after:now',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Vérifier que la publication appartient au workspace
        |--------------------------------------------------------------------------
        */

        $publication = $workspace
            ->publications()
            ->findOrFail($validated['publication_id']);

        /*
        |--------------------------------------------------------------------------
        | Empêcher une double programmation
        |--------------------------------------------------------------------------
        */

        if ($publication->status === 'scheduled') {
            return response()->json([
                'message' => 'Cette publication est déjà planifiée.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Créer le ScheduledPost
        |--------------------------------------------------------------------------
        |
        | IMPORTANT :
        | On enregistre seulement la date ici.
        |
        | On NE lance PAS DispatchToN8nJob ici.
        | La commande posts:dispatch-due s'occupera de publier le post
        | lorsque scheduled_at <= now().
        |
        */

        $scheduledPost = ScheduledPost::create([
            'workspace_id' => $workspace->id,
            'publication_id' => $publication->id,
            'social_account_id' => $validated['social_account_id'],
            'scheduled_at' => $validated['scheduled_at'],
            'status' => 'pending',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Mettre la publication en scheduled
        |--------------------------------------------------------------------------
        */

        $publication->update([
            'status' => 'scheduled',
        ]);

        return response()->json([
            'message' => 'Publication planifiée avec succès.',
            'scheduled_post' => $scheduledPost->load([
                'publication',
                'socialAccount',
            ]),
        ], 201);
    }

    /**
     * Afficher un post planifié.
     */
    public function show(
        Request $request,
        string $workspaceId,
        string $id
    ) {
        $workspace = Workspace::where(
            'user_id',
            $request->user()->id
        )->findOrFail($workspaceId);

        $scheduledPost = $workspace
            ->scheduledPosts()
            ->with([
                'publication',
                'socialAccount',
            ])
            ->findOrFail($id);

        return response()->json($scheduledPost);
    }

    /**
     * Replanifier un post.
     */
    public function update(
        Request $request,
        string $workspaceId,
        string $id
    ) {
        $workspace = Workspace::where(
            'user_id',
            $request->user()->id
        )->findOrFail($workspaceId);

        $scheduledPost = $workspace
            ->scheduledPosts()
            ->findOrFail($id);

        /*
        |--------------------------------------------------------------------------
        | Seulement pending ou failed peuvent être replanifiés
        |--------------------------------------------------------------------------
        */

        if (
            !in_array(
                $scheduledPost->status,
                ['pending', 'failed'],
                true
            )
        ) {
            return response()->json([
                'message' =>
                    'Seuls les posts en attente ou en échec peuvent être replanifiés.',
            ], 422);
        }

        $validated = $request->validate([
            'scheduled_at' => [
                'required',
                'date',
                'after:now',
            ],

            'social_account_id' => [
                'required',
                'integer',
                'exists:social_accounts,id',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Modifier la programmation
        |--------------------------------------------------------------------------
        |
        | Encore une fois :
        | PAS de DispatchToN8nJob ici.
        |
        | posts:dispatch-due détectera automatiquement la nouvelle heure.
        |
        */

        $scheduledPost->update([
            'scheduled_at' => $validated['scheduled_at'],
            'social_account_id' => $validated['social_account_id'],
            'status' => 'pending',
            'error_message' => null,
            'retry_count' => 0,
            'n8n_execution_id' => null,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Remettre la publication en scheduled
        |--------------------------------------------------------------------------
        */

        if ($scheduledPost->publication) {
            $scheduledPost->publication->update([
                'status' => 'scheduled',
            ]);
        }

        return response()->json([
            'message' => 'Post replanifié avec succès.',
            'scheduled_post' => $scheduledPost->fresh()->load([
                'publication',
                'socialAccount',
            ]),
        ]);
    }

    /**
     * Annuler un post planifié.
     */
    public function destroy(
        Request $request,
        string $workspaceId,
        string $id
    ) {
        $workspace = Workspace::where(
            'user_id',
            $request->user()->id
        )->findOrFail($workspaceId);

        $scheduledPost = $workspace
            ->scheduledPosts()
            ->with('publication')
            ->findOrFail($id);

        /*
        |--------------------------------------------------------------------------
        | Un post publié ne peut plus être annulé
        |--------------------------------------------------------------------------
        */

        if ($scheduledPost->status === 'published') {
            return response()->json([
                'message' =>
                    'Un post déjà publié ne peut pas être annulé.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Annuler le ScheduledPost
        |--------------------------------------------------------------------------
        */

        $scheduledPost->update([
            'status' => 'cancelled',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Remettre la publication en draft
        |--------------------------------------------------------------------------
        */

        if ($scheduledPost->publication) {
            $scheduledPost->publication->update([
                'status' => 'draft',
            ]);
        }

        return response()->json([
            'message' => 'Post planifié annulé avec succès.',
        ]);
    }
}