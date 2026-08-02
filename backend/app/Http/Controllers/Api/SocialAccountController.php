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
            'provider'         => ['nullable', 'string'],
            'platform'         => ['nullable', 'string'],
            'provider_user_id' => ['nullable', 'string', 'max:255'],
            'account_id'       => ['nullable', 'string', 'max:255'],
            'provider_name'    => ['nullable', 'string', 'max:255'],
            'account_name'     => ['nullable', 'string', 'max:255'],
            'provider_email'   => ['nullable', 'string', 'email'],
            'avatar'           => ['nullable', 'string'],
            'access_token'     => ['nullable', 'string'],
            'refresh_token'    => ['nullable', 'string'],
            'token_expires_at' => ['nullable', 'date'],
            'metadata'         => ['nullable', 'array'],
        ]);

        $provider = $validated['provider'] ?? $validated['platform'] ?? 'facebook';
        $providerUserId = $validated['provider_user_id'] ?? $validated['account_id'] ?? (string) time();
        $providerName = $validated['provider_name'] ?? $validated['account_name'] ?? null;

        $account = $workspace->socialAccounts()->updateOrCreate(
            [
                'user_id'          => $request->user()->id,
                'workspace_id'     => $workspace->id,
                'provider'         => $provider,
                'provider_user_id' => $providerUserId,
            ],
            [
                'provider_name'    => $providerName,
                'provider_email'   => $validated['provider_email'] ?? null,
                'avatar'           => $validated['avatar'] ?? null,
                'access_token'     => $validated['access_token'] ?? 'mock_token',
                'refresh_token'    => $validated['refresh_token'] ?? null,
                'token_expires_at' => $validated['token_expires_at'] ?? null,
                'metadata'         => $validated['metadata'] ?? null,
            ]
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
            'provider_name'    => ['nullable', 'string', 'max:255'],
            'account_name'     => ['nullable', 'string', 'max:255'],
            'provider_email'   => ['nullable', 'string', 'email'],
            'avatar'           => ['nullable', 'string'],
            'access_token'     => ['nullable', 'string'],
            'refresh_token'    => ['nullable', 'string'],
            'token_expires_at' => ['nullable', 'date'],
            'metadata'         => ['nullable', 'array'],
        ]);

        if (isset($validated['account_name']) && !isset($validated['provider_name'])) {
            $validated['provider_name'] = $validated['account_name'];
            unset($validated['account_name']);
        }

        $account->update(array_filter($validated, fn($value) => $value !== null));

        return response()->json([
            'message'        => 'Compte social mis à jour avec succès',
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
