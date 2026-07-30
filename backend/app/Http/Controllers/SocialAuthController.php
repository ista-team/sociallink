<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SocialAuthController extends Controller
{
    public function start(Request $request)
    {
        $request->validate([
            'workspace_id' => [
                'required',
                'integer',
                'exists:workspaces,id',
            ],
        ]);

        $workspace = Workspace::where('id', $request->workspace_id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $oauthToken = Str::random(64);

        Cache::put(
            'facebook_oauth_' . $oauthToken,
            [
                'user_id' => $request->user()->id,
                'workspace_id' => $workspace->id,
            ],
            now()->addMinutes(10)
        );

        return response()->json([
            'url' => url(
                '/auth/facebook?oauth_token=' . $oauthToken
            ),
        ]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        $oauthToken = $request->query('oauth_token');

        if (!$oauthToken) {
            abort(400, 'Le token OAuth est obligatoire.');
        }

        $oauthData = Cache::get(
            'facebook_oauth_' . $oauthToken
        );

        if (!$oauthData) {
            abort(401, 'Le token OAuth est invalide ou expiré.');
        }

        session([
            'facebook_user_id' => $oauthData['user_id'],
            'facebook_workspace_id' => $oauthData['workspace_id'],
        ]);

        Cache::forget(
            'facebook_oauth_' . $oauthToken
        );

        return Socialite::driver('facebook')
            ->setScopes([])
            ->redirect();
    }

    public function callback(): RedirectResponse
    {
        $workspaceId = session('facebook_workspace_id');
        $userId = session('facebook_user_id');

        try {
            if (!$workspaceId || !$userId) {
                throw new \RuntimeException(
                    'Les informations OAuth sont absentes de la session.'
                );
            }

            $workspace = Workspace::where('id', $workspaceId)
                ->where('user_id', $userId)
                ->firstOrFail();

            $facebookUser = Socialite::driver('facebook')->user();

            $expiresIn = $facebookUser->expiresIn ?? null;

            SocialAccount::updateOrCreate(
                [
                    'user_id' => $userId,
                    'workspace_id' => $workspace->id,
                    'provider' => 'facebook',
                    'provider_user_id' => $facebookUser->getId(),
                ],
                [
                    'provider_name' => $facebookUser->getName(),
                    'provider_email' => $facebookUser->getEmail(),
                    'avatar' => $facebookUser->getAvatar(),
                    'access_token' => $facebookUser->token,
                    'refresh_token' => $facebookUser->refreshToken ?? null,
                    'token_expires_at' => $expiresIn
                        ? now()->addSeconds($expiresIn)
                        : null,
                    'metadata' => [
                        'nickname' => $facebookUser->getNickname(),
                    ],
                ]
            );

            session()->forget([
                'facebook_user_id',
                'facebook_workspace_id',
            ]);

            return redirect(
                "http://localhost:5173/workspaces/{$workspaceId}/social-accounts?facebook=success"
            );
        } catch (\Throwable $exception) {
            report($exception);

            session()->forget([
                'facebook_user_id',
                'facebook_workspace_id',
            ]);

            if (!$workspaceId) {
                return redirect(
                    'http://localhost:5173?facebook=error'
                );
            }

            return redirect(
                "http://localhost:5173/workspaces/{$workspaceId}/social-accounts?facebook=error"
            );
        }
    }




    public function startInstagram(Request $request){

    $validated = $request->validate([
        'workspace_id' => [
            'required',
            'integer',
            'exists:workspaces,id',
        ],
    ]);

    $workspace = Workspace::where('id', $validated['workspace_id'])
        ->where('user_id', $request->user()->id)
        ->firstOrFail();

    $oauthToken = Str::random(64);

    Cache::put(
         'instagram_oauth_' . $oauthToken,
        [
            'user_id' => $request->user()->id,
            'workspace_id' => $workspace->id,
        ],
        now()->addMinutes(10)
    );

    return response()->json([
        'url' => url('/auth/instagram')
            . '?oauth_token='
            . $oauthToken,
    ]);

}
public function redirectInstagram(Request $request): RedirectResponse
{
    $oauthToken = $request->query('oauth_token');

    if (!$oauthToken) {
        abort(400, 'Le token OAuth Instagram est obligatoire.');
    }

    $oauthData = Cache::get('instagram_oauth_' . $oauthToken);

    if (!$oauthData) {
        abort(401, 'Le token OAuth Instagram est invalide ou expiré.');
    }

    session([
        'instagram_user_id' => $oauthData['user_id'],
        'instagram_workspace_id' => $oauthData['workspace_id'],
        'instagram_oauth_state' => $oauthToken,
    ]);

    Cache::forget('instagram_oauth_' . $oauthToken);

    $query = http_build_query([
        'client_id' => config('services.instagram.client_id'),
        'redirect_uri' => config('services.instagram.redirect'),
        'response_type' => 'code',
        'scope' => implode(',', [
            'instagram_business_basic',
            'instagram_business_content_publish',
        ]),
        'state' => $oauthToken,
    ]);

    return redirect(
        'https://api.instagram.com/oauth/authorize?' . $query
    );
}
public function callbackInstagram(Request $request): RedirectResponse
{
    $workspaceId = session('instagram_workspace_id');
    $userId = session('instagram_user_id');
    $savedState = session('instagram_oauth_state');

    try {
        /*
         * 1. Vérifier si l'utilisateur a refusé l'autorisation.
         */
        if ($request->filled('error')) {
            throw new \RuntimeException(
                $request->query(
                    'error_description',
                    'L’autorisation Instagram a été refusée.'
                )
            );
        }

        /*
         * 2. Vérifier les informations conservées dans la session.
         */
        if (!$workspaceId || !$userId) {
            throw new \RuntimeException(
                'Les informations OAuth Instagram sont absentes de la session.'
            );
        }

        /*
         * 3. Vérifier le paramètre state pour protéger le flux OAuth.
         */
        $returnedState = $request->query('state');

        if (
            !$savedState ||
            !$returnedState ||
            !hash_equals((string) $savedState, (string) $returnedState)
        ) {
            throw new \RuntimeException(
                'Le paramètre state Instagram est invalide.'
            );
        }

        /*
         * 4. Vérifier que le workspace appartient à l'utilisateur.
         */
        $workspace = Workspace::where('id', $workspaceId)
            ->where('user_id', $userId)
            ->firstOrFail();

        /*
         * 5. Récupérer le code envoyé par Instagram.
         */
        $code = $request->query('code');

        if (!$code) {
            throw new \RuntimeException(
                'Instagram n’a pas retourné de code OAuth.'
            );
        }

        /*
         * 6. Échanger le code contre un token de courte durée.
         */
        $shortTokenResponse = Http::asForm()->post(
            'https://api.instagram.com/oauth/access_token',
            [
                'client_id' =>
                    config('services.instagram.client_id'),

                'client_secret' =>
                    config('services.instagram.client_secret'),

                'grant_type' =>
                    'authorization_code',

                'redirect_uri' =>
                    config('services.instagram.redirect'),

                'code' =>
                    $code,
            ]
        );

        if ($shortTokenResponse->failed()) {
            Log::error('Instagram short token error', [
                'status' => $shortTokenResponse->status(),
                'response' => $shortTokenResponse->json(),
            ]);

            throw new \RuntimeException(
                'Impossible de récupérer le token Instagram.'
            );
        }

        $shortAccessToken =
            $shortTokenResponse->json('access_token');

        $instagramUserId =
            $shortTokenResponse->json('user_id');

        if (!$shortAccessToken) {
            throw new \RuntimeException(
                'Le token Instagram est absent de la réponse.'
            );
        }

        /*
         * 7. Échanger le token court contre un token longue durée.
         */
        $longTokenResponse = Http::get(
            'https://graph.instagram.com/access_token',
            [
                'grant_type' => 'ig_exchange_token',

                'client_secret' =>
                    config('services.instagram.client_secret'),

                'access_token' =>
                    $shortAccessToken,
            ]
        );

        if ($longTokenResponse->successful()) {
            $accessToken =
                $longTokenResponse->json('access_token')
                ?? $shortAccessToken;

            $expiresIn =
                $longTokenResponse->json('expires_in');
        } else {
            /*
             * Pendant les premiers tests, on peut conserver le token court
             * si l'échange longue durée échoue.
             */
            Log::warning('Instagram long token exchange failed', [
                'status' => $longTokenResponse->status(),
                'response' => $longTokenResponse->json(),
            ]);

            $accessToken = $shortAccessToken;
            $expiresIn = 3600;
        }

        /*
         * 8. Récupérer le profil Instagram professionnel.
         */
        $profileResponse = Http::get(
            'https://graph.instagram.com/me',
            [
                'fields' => implode(',', [
                    'user_id',
                    'username',
                    'name',
                    'account_type',
                    'profile_picture_url',
                ]),

                'access_token' => $accessToken,
            ]
        );

        if ($profileResponse->failed()) {
            Log::error('Instagram profile error', [
                'status' => $profileResponse->status(),
                'response' => $profileResponse->json(),
            ]);

            throw new \RuntimeException(
                'Impossible de récupérer le profil Instagram.'
            );
        }

        $profile = $profileResponse->json();

        /*
         * Meta peut retourner user_id ou id selon l'endpoint/version.
         */
        $providerUserId =
            $profile['user_id']
            ?? $profile['id']
            ?? $instagramUserId;

        if (!$providerUserId) {
            throw new \RuntimeException(
                'L’identifiant du compte Instagram est absent.'
            );
        }

        /*
         * 9. Enregistrer ou mettre à jour le compte Instagram.
         */
        SocialAccount::updateOrCreate(
            [
                'user_id' => $userId,
                'workspace_id' => $workspace->id,
                'provider' => 'instagram',
                'provider_user_id' => (string) $providerUserId,
            ],
            [
                'provider_name' =>
                    $profile['username']
                    ?? $profile['name']
                    ?? 'Instagram',

                'provider_email' => null,

                'avatar' =>
                    $profile['profile_picture_url']
                    ?? null,

                /*
                 * Ton modèle utilise déjà le cast encrypted.
                 * Laravel chiffrera automatiquement ce token.
                 */
                'access_token' => $accessToken,

                'refresh_token' => null,

                'token_expires_at' => $expiresIn
                    ? now()->addSeconds((int) $expiresIn)
                    : null,

                'metadata' => [
                    'username' =>
                        $profile['username'] ?? null,

                    'name' =>
                        $profile['name'] ?? null,

                    'account_type' =>
                        $profile['account_type'] ?? null,
                ],
            ]
        );

        /*
         * 10. Nettoyer la session.
         */
        session()->forget([
            'instagram_user_id',
            'instagram_workspace_id',
            'instagram_oauth_state',
        ]);

        /*
         * 11. Retourner vers Vue.
         */
        return redirect(
            "http://localhost:5173/workspaces/{$workspaceId}/social-accounts?instagram=success"
        );
    } catch (\Throwable $exception) {
        report($exception);

        Log::error('Instagram OAuth callback failed', [
            'message' => $exception->getMessage(),
        ]);

        session()->forget([
            'instagram_user_id',
            'instagram_workspace_id',
            'instagram_oauth_state',
        ]);

        if (!$workspaceId) {
            return redirect(
                'http://localhost:5173?instagram=error'
            );
        }

        return redirect(
            "http://localhost:5173/workspaces/{$workspaceId}/social-accounts?instagram=error"
        );
    }
}
}
