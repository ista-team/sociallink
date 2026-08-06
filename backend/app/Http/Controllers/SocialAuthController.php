<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    /**
     * URL du frontend utilisée après le callback OAuth.
     */
    private function getFrontendUrl(): string
    {
        return rtrim(
            (string) config(
                'services.frontend.url',
                'http://localhost:5173'
            ),
            '/'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Facebook OAuth
    |--------------------------------------------------------------------------
    */

    public function start(Request $request)
    {
        $validated = $request->validate([
            'workspace_id' => [
                'required',
                'integer',
                'exists:workspaces,id',
            ],
        ]);

        $workspace = Workspace::query()
            ->whereKey($validated['workspace_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $oauthToken = Str::random(64);

        Cache::put(
            'facebook_oauth_' . $oauthToken,
            [
                'user_id' => $request->user()->id,
                'workspace_id' => $workspace->id,
                'frontend_url' => $this->getFrontendUrl(),
            ],
            now()->addMinutes(30)
        );

        return response()->json([
            'url' => url(
                '/auth/facebook?oauth_token='
                . urlencode($oauthToken)
            ),
        ]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        $oauthToken = (string) $request->query('oauth_token', '');

        if ($oauthToken === '') {
            abort(
                400,
                'Le token OAuth Facebook est obligatoire.'
            );
        }

        $oauthData = Cache::get(
            'facebook_oauth_' . $oauthToken
        );

        if (!$oauthData) {
            abort(
                401,
                'Le token OAuth Facebook est invalide ou expiré.'
            );
        }

        /*
         * Ne pas supprimer le cache ici.
         * Facebook renverra $oauthToken dans le paramètre state,
         * puis callback() utilisera ce state pour retrouver le workspace.
         */
        return Socialite::driver('facebook')
            ->stateless()
            ->setScopes([
                'pages_show_list',
                'pages_read_engagement',
                'pages_manage_posts',
            ])
            ->with([
                'state' => $oauthToken,
                'auth_type' => 'rerequest',
            ])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');

        $oauthData = $state !== ''
            ? Cache::get('facebook_oauth_' . $state)
            : null;

        $workspaceId = $oauthData['workspace_id'] ?? null;
        $userId = $oauthData['user_id'] ?? null;
        $frontendUrl = rtrim(
            (string) (
                $oauthData['frontend_url']
                ?? $this->getFrontendUrl()
            ),
            '/'
        );

        try {
            if ($request->filled('error')) {
                throw new \RuntimeException(
                    (string) $request->query(
                        'error_description',
                        'L’autorisation Facebook a été refusée.'
                    )
                );
            }

            if ($state === '') {
                throw new \RuntimeException(
                    'Le paramètre state Facebook est absent.'
                );
            }

            if (!$oauthData || !$workspaceId || !$userId) {
                throw new \RuntimeException(
                    'Les informations OAuth Facebook sont absentes ou expirées du cache.'
                );
            }

            $workspace = Workspace::query()
                ->whereKey($workspaceId)
                ->where('user_id', $userId)
                ->firstOrFail();

            /*
             * Socialite retourne un User Access Token.
             * Ce token sert à récupérer les Pages et leurs Page Access Tokens.
             */
            $facebookUser = Socialite::driver('facebook')
                ->stateless()
                ->user();

            $userAccessToken = preg_replace(
                '/\\s+/',
                '',
                trim((string) $facebookUser->token)
            );

            if ($userAccessToken === '') {
                throw new \RuntimeException(
                    'Facebook n’a pas retourné de token utilisateur valide.'
                );
            }

            /* Vérifier les permissions réellement accordées. */
            $permissionsResponse = Http::get(
                'https://graph.facebook.com/v26.0/me/permissions',
                [
                    'access_token' => $userAccessToken,
                ]
            );

            if ($permissionsResponse->failed()) {
                Log::error(
                    'Facebook permissions request failed',
                    [
                        'status' => $permissionsResponse->status(),
                        'response' => $permissionsResponse->json(),
                    ]
                );

                throw new \RuntimeException(
                    'Impossible de vérifier les permissions Facebook.'
                );
            }

            $grantedPermissions = collect(
                $permissionsResponse->json('data', [])
            )
                ->filter(
                    static fn (array $permission): bool =>
                        ($permission['status'] ?? null) === 'granted'
                )
                ->pluck('permission')
                ->values()
                ->all();

            $requiredPermissions = [
                'pages_show_list',
                'pages_read_engagement',
                'pages_manage_posts',
            ];

            $missingPermissions = array_values(
                array_diff(
                    $requiredPermissions,
                    $grantedPermissions
                )
            );

            if ($missingPermissions !== []) {
                throw new \RuntimeException(
                    'Permissions Facebook manquantes : '
                    . implode(', ', $missingPermissions)
                    . '. Reconnectez le compte Facebook et acceptez toutes les autorisations.'
                );
            }

            /*
             * Récupérer les Pages administrées.
             * Chaque Page contient son propre Page Access Token.
             */
            $pagesResponse = Http::get(
                'https://graph.facebook.com/v26.0/me/accounts',
                [
                    'access_token' => $userAccessToken,
                    'fields' => implode(',', [
                        'id',
                        'name',
                        'access_token',
                        'category',
                        'tasks',
                        'picture',
                    ]),
                    'limit' => 100,
                ]
            );

            if ($pagesResponse->failed()) {
                Log::error(
                    'Facebook pages request failed',
                    [
                        'status' => $pagesResponse->status(),
                        'response' => $pagesResponse->json(),
                    ]
                );

                throw new \RuntimeException(
                    (string) $pagesResponse->json(
                        'error.message',
                        'Impossible de récupérer les Pages Facebook.'
                    )
                );
            }

            $pages = collect(
                $pagesResponse->json('data', [])
            )
                ->filter(
                    static function (array $page): bool {
                        $pageToken = preg_replace(
                            '/\\s+/',
                            '',
                            trim((string) ($page['access_token'] ?? ''))
                        );

                        return !empty($page['id'])
                            && !empty($page['name'])
                            && $pageToken !== '';
                    }
                )
                ->values();

            if ($pages->isEmpty()) {
                throw new \RuntimeException(
                    'Aucune Page Facebook administrable n’a été trouvée.'
                );
            }

            $savedPageIds = [];

            foreach ($pages as $page) {
                $pageId = (string) $page['id'];
                $tasks = is_array($page['tasks'] ?? null)
                    ? $page['tasks']
                    : [];

                if (
                    $tasks !== []
                    && !in_array('CREATE_CONTENT', $tasks, true)
                ) {
                    Log::warning(
                        'Facebook Page ignored: CREATE_CONTENT task missing',
                        [
                            'page_id' => $pageId,
                            'page_name' => $page['name'],
                            'tasks' => $tasks,
                        ]
                    );

                    continue;
                }

                $pageAccessToken = preg_replace(
                    '/\\s+/',
                    '',
                    trim((string) $page['access_token'])
                );

                $pictureUrl =
                    $page['picture']['data']['url']
                    ?? null;

                SocialAccount::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'workspace_id' => $workspace->id,
                        'provider' => 'facebook',
                        'provider_user_id' => $pageId,
                    ],
                    [
                        'provider_name' => (string) $page['name'],
                        'provider_email' => null,
                        'avatar' => $pictureUrl,
                        'access_token' => $pageAccessToken,
                        'refresh_token' => null,
                        'token_expires_at' => null,
                        'metadata' => [
                            'account_type' => 'facebook_page',
                            'page_id' => $pageId,
                            'page_name' => (string) $page['name'],
                            'category' => $page['category'] ?? null,
                            'tasks' => $tasks,
                            'facebook_user_id' =>
                                (string) $facebookUser->getId(),
                            'facebook_user_name' =>
                                $facebookUser->getName(),
                            'granted_permissions' =>
                                $grantedPermissions,
                        ],
                    ]
                );

                $savedPageIds[] = $pageId;
            }

            if ($savedPageIds === []) {
                throw new \RuntimeException(
                    'Aucune Page Facebook ne possède l’autorisation CREATE_CONTENT.'
                );
            }

            /*
             * Supprimer les anciens comptes Facebook du workspace
             * qui ne correspondent plus aux Pages retournées.
             */
            SocialAccount::query()
                ->where('user_id', $userId)
                ->where('workspace_id', $workspace->id)
                ->where('provider', 'facebook')
                ->whereNotIn('provider_user_id', $savedPageIds)
                ->delete();

            Cache::forget('facebook_oauth_' . $state);

            return redirect(
                "{$frontendUrl}/workspaces/{$workspaceId}"
                . '/social-accounts?facebook=success'
                . '&pages=' . count($savedPageIds)
            );
        } catch (\Throwable $exception) {
            report($exception);

            Log::error(
                'Facebook OAuth callback failed',
                [
                    'message' => $exception->getMessage(),
                    'workspace_id' => $workspaceId,
                    'user_id' => $userId,
                    'state_present' => $state !== '',
                ]
            );

            if ($state !== '') {
                Cache::forget('facebook_oauth_' . $state);
            }

            $errorMessage = urlencode(
                $exception->getMessage()
            );

            if (!$workspaceId) {
                return redirect(
                    "{$frontendUrl}?facebook=error"
                    . "&msg={$errorMessage}"
                );
            }

            return redirect(
                "{$frontendUrl}/workspaces/{$workspaceId}"
                . '/social-accounts?facebook=error'
                . "&msg={$errorMessage}"
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Instagram OAuth
    |--------------------------------------------------------------------------
    */

    public function startInstagram(Request $request)
    {
        $validated = $request->validate([
            'workspace_id' => [
                'required',
                'integer',
                'exists:workspaces,id',
            ],
        ]);

        $workspace = Workspace::query()
            ->whereKey($validated['workspace_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $oauthToken = Str::random(64);

        /*
         * La même clé sera conservée pendant tout le flux OAuth :
         *
         * startInstagram()
         *     ↓
         * redirectInstagram()
         *     ↓
         * Instagram
         *     ↓
         * callbackInstagram()
         */
        Cache::put(
            'instagram_oauth_' . $oauthToken,
            [
                'user_id' => $request->user()->id,
                'workspace_id' => $workspace->id,
            ],
            now()->addMinutes(15)
        );

        return response()->json([
            'url' => url(
                '/auth/instagram?oauth_token=' . $oauthToken
            ),
        ]);
    }

    public function redirectInstagram(
        Request $request
    ): RedirectResponse {
        $oauthToken = $request->query('oauth_token');

        if (!$oauthToken) {
            abort(
                400,
                'Le token OAuth Instagram est obligatoire.'
            );
        }

        $oauthData = Cache::get(
            'instagram_oauth_' . $oauthToken
        );

        if (!$oauthData) {
            abort(
                401,
                'Le token OAuth Instagram est invalide ou expiré.'
            );
        }

        /*
         * Ne pas supprimer la clé ici.
         * callbackInstagram() doit encore pouvoir la récupérer.
         */
        $query = http_build_query([
            'client_id' =>
                config('services.instagram.client_id'),

            'redirect_uri' =>
                config('services.instagram.redirect'),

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

    public function callbackInstagram(
        Request $request
    ): RedirectResponse {
        $returnedState = $request->query('state');
        $frontendUrl = $this->getFrontendUrl();

        $oauthData = $returnedState
            ? Cache::get(
                'instagram_oauth_' . $returnedState
            )
            : null;

        $workspaceId =
            $oauthData['workspace_id'] ?? null;

        $userId =
            $oauthData['user_id'] ?? null;

        try {
            /*
             * 1. Vérifier si l’utilisateur a refusé
             * l’autorisation.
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
             * 2. Vérifier le paramètre state.
             */
            if (!$returnedState) {
                throw new \RuntimeException(
                    'Le paramètre state Instagram est absent.'
                );
            }

            /*
             * 3. Vérifier les informations enregistrées
             * dans le cache.
             */
            if (!$oauthData || !$workspaceId || !$userId) {
                throw new \RuntimeException(
                    'Les informations OAuth Instagram sont absentes ou expirées du cache.'
                );
            }

            Log::info('Instagram OAuth callback reçu', [
                'state_present' => true,
                'cache_exists' => true,
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
            ]);

            /*
             * 4. Vérifier que le workspace appartient bien
             * à l’utilisateur.
             */
            $workspace = Workspace::query()
                ->whereKey($workspaceId)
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
             * 6. Échanger le code contre un token court.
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

                    'code' => $code,
                ]
            );

            if ($shortTokenResponse->failed()) {
                Log::error('Instagram short token error', [
                    'status' =>
                        $shortTokenResponse->status(),

                    'response' =>
                        $shortTokenResponse->json(),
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
             * 7. Essayer d’obtenir un token longue durée.
             */
            $longTokenResponse = Http::get(
                'https://graph.instagram.com/access_token',
                [
                    'grant_type' =>
                        'ig_exchange_token',

                    'client_secret' =>
                        config(
                            'services.instagram.client_secret'
                        ),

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
                Log::warning(
                    'Instagram long token exchange failed',
                    [
                        'status' =>
                            $longTokenResponse->status(),

                        'response' =>
                            $longTokenResponse->json(),
                    ]
                );

                /*
                 * En cas d’échec du token long, on utilise
                 * temporairement le token court.
                 */
                $accessToken = $shortAccessToken;
                $expiresIn = 3600;
            }

            /*
             * 8. Récupérer les informations du profil.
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
             * 9. Enregistrer ou mettre à jour le compte.
             */
            SocialAccount::updateOrCreate(
                [
                    'user_id' => $userId,
                    'workspace_id' => $workspace->id,
                    'provider' => 'instagram',
                    'provider_user_id' =>
                        (string) $providerUserId,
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
                     * Le modèle SocialAccount chiffre
                     * automatiquement le token grâce au cast
                     * encrypted.
                     */
                    'access_token' => $accessToken,

                    'refresh_token' => null,

                    'token_expires_at' => $expiresIn
                        ? now()->addSeconds(
                            (int) $expiresIn
                        )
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
             * 10. Supprimer le cache seulement après avoir
             * terminé correctement tout le flux.
             */
            Cache::forget(
                'instagram_oauth_' . $returnedState
            );

            /*
             * 11. Retourner vers le frontend du navigateur.
             */
            return redirect(
                "{$frontendUrl}/workspaces/{$workspaceId}/social-accounts?instagram=success"
            );
        } catch (\Throwable $exception) {
            report($exception);

            Log::error('Instagram OAuth callback failed', [
                'message' => $exception->getMessage(),
                'state' => $returnedState,
                'workspace_id' => $workspaceId,
            ]);

            if ($returnedState) {
                Cache::forget('instagram_oauth_' . $returnedState);
            }

            $errorMsg = urlencode($exception->getMessage());

            if (!$workspaceId) {
                return redirect(
                    "{$frontendUrl}?instagram=error&msg={$errorMsg}"
                );
            }

            return redirect(
                "{$frontendUrl}/workspaces/{$workspaceId}/social-accounts?instagram=error&msg={$errorMsg}"
            );
        }
    }
}