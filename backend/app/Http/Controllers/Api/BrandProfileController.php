<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\Request;

class BrandProfileController extends Controller
{
    /**
     * Afficher le profil de marque d'un workspace.
     */
    public function show(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $profile = $workspace->brandProfile;

        if (!$profile) {
            return response()->json(['message' => 'Aucun profil de marque trouvé.'], 404);
        }

        return response()->json($profile);
    }

    /**
     * Créer ou mettre à jour le profil de marque d'un workspace.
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
            'message' => 'Profil de marque enregistré avec succès',
            'brand_profile' => $profile,
        ], 200);
    }

    /**
     * Supprimer le profil de marque d'un workspace.
     */
    public function destroy(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $profile = $workspace->brandProfile;

        if (!$profile) {
            return response()->json(['message' => 'Aucun profil de marque trouvé.'], 404);
        }

        $profile->delete();

        return response()->json(['message' => 'Profil de marque supprimé avec succès']);
    }
}
