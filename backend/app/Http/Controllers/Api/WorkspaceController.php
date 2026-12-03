<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\Request;

class WorkspaceController extends Controller
{
    /**
     * Afficher uniquement les workspaces de l'utilisateur connecté.
     */
    public function index(Request $request)
    {
        $workspaces = Workspace::where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json($workspaces);
    }

    /**
     * Créer un workspace pour l'utilisateur connecté.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $workspace = Workspace::create([
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'message' => 'Workspace créé avec succès.',
            'workspace' => $workspace,
        ], 201);
    }

    /**
     * Afficher un workspace appartenant à l'utilisateur connecté.
     */
    public function show(Request $request, string $id)
    {
        $workspace = Workspace::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return response()->json($workspace);
    }

    /**
     * Modifier un workspace appartenant à l'utilisateur connecté.
     */
    public function update(Request $request, string $id)
    {
        $workspace = Workspace::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $workspace->update($validated);

        return response()->json([
            'message' => 'Workspace modifié avec succès.',
            'workspace' => $workspace->fresh(),
        ]);
    }

    /**
     * Supprimer un workspace appartenant à l'utilisateur connecté.
     */
    public function destroy(Request $request, string $id)
    {
        $workspace = Workspace::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $workspace->delete();

        return response()->json([
            'message' => 'Workspace supprimé avec succès.',
        ]);
    }
}