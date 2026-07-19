<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Http\Request;

class SocialAccountController extends Controller
{
    /**
     * Lister les comptes sociaux d'un workspace.
     */
    public function index(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        return response()->json($workspace->socialAccounts);
    }

    /**
     * Connecter un nouveau compte social.
     */
    public function store(Request $request, string $workspaceId)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $validated = $request->validate([
            'platform'         => ['required', 'string', 'in:facebook,instagram,twitter,linkedin,tiktok,youtube,pinterest'],
            'account_name'     => ['nullable', 'string', 'max:255'],
            'account_id'       => ['nullable', 'string', 'max:255'],
            'access_token'     => ['nullable', 'string'],
            'refresh_token'    => ['nullable', 'string'],
            'token_expires_at' => ['nullable', 'date'],
            'is_active'        => ['nullable', 'boolean'],
            'metadata'         => ['nullable', 'array'],
        ]);

        $account = $workspace->socialAccounts()->updateOrCreate(
            [
                'platform'   => $validated['platform'],
                'account_id' => $validated['account_id'] ?? null,
            ],
            $validated
        );

        return response()->json([
            'message'        => 'Compte social connecté avec succès',
            'social_account' => $account->makeHidden(['access_token', 'refresh_token']),
        ], 201);
    }

    /**
     * Afficher un compte social.
     */
    public function show(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $account = $workspace->socialAccounts()->findOrFail($id);

        return response()->json($account);
    }

    /**
     * Mettre à jour un compte social.
     */
    public function update(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $account = $workspace->socialAccounts()->findOrFail($id);

        $validated = $request->validate([
            'account_name'     => ['nullable', 'string', 'max:255'],
            'access_token'     => ['nullable', 'string'],
            'refresh_token'    => ['nullable', 'string'],
            'token_expires_at' => ['nullable', 'date'],
            'is_active'        => ['nullable', 'boolean'],
            'metadata'         => ['nullable', 'array'],
        ]);

        $account->update($validated);

        return response()->json([
            'message'        => 'Compte social mis à jour avec succès',
            // Fix #7: always hide sensitive tokens in API responses
            'social_account' => $account->makeHidden(['access_token', 'refresh_token']),
        ]);

    }

    /**
     * Déconnecter (supprimer) un compte social.
     */
    public function destroy(Request $request, string $workspaceId, string $id)
    {
        $workspace = Workspace::where('user_id', $request->user()->id)
            ->findOrFail($workspaceId);

        $account = $workspace->socialAccounts()->findOrFail($id);
        $account->delete();

        return response()->json(['message' => 'Compte social déconnecté avec succès']);
    }
}
