<?php

namespace KintareStudio\KintarePelican\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use KintareStudio\KintarePelican\Models\KintareUserLink;
use RuntimeException;

class KintareOidcService
{
    public function __construct(
        private readonly Ed25519Service $ed25519,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('kintare-pelican.sso_enabled', false)
            && trim((string) config('kintare-pelican.kintare_url', '')) !== ''
            && trim((string) config('kintare-pelican.oauth_client_id', '')) !== '';
    }

    public function callbackUrl(): string
    {
        return rtrim((string) config('app.url', ''), '/') . '/auth/kintare/callback';
    }

    /**
     * Fetch and cache Kintare's OpenID Connect discovery document.
     *
     * @return array<string, mixed>
     */
    public function discovery(): array
    {
        $kintareUrl = rtrim((string) config('kintare-pelican.kintare_url', ''), '/');
        if ($kintareUrl === '') {
            throw new RuntimeException('Kintare URL is not configured.');
        }

        $cacheKey = 'kintare_pelican_oidc_discovery_' . sha1($kintareUrl);

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($kintareUrl): array {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get("{$kintareUrl}/.well-known/openid-configuration")
                ->throw()
                ->json();

            if (!is_array($response) || empty($response['authorization_endpoint']) || empty($response['token_endpoint'])) {
                throw new RuntimeException('Invalid Kintare OpenID Connect discovery metadata.');
            }

            return $response;
        });
    }

    /**
     * Build the authorization URL with PKCE S256 and store state/verifier in session.
     */
    public function buildAuthorizationUrl(string $state, string $nonce, string $codeVerifier): string
    {
        $discovery = $this->discovery();
        $clientId = trim((string) config('kintare-pelican.oauth_client_id', ''));
        if ($clientId === '') {
            throw new RuntimeException('Kintare OAuth client ID is not configured.');
        }

        $challenge = $this->base64UrlEncode(hash('sha256', $codeVerifier, true));
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $this->callbackUrl(),
            'scope' => 'openid profile email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        return $discovery['authorization_endpoint'] . '?' . $query;
    }

    /**
     * Exchange the authorization code for tokens and return verified identity claims.
     *
     * @return array{sub: string, email: ?string, username: ?string, is_admin: bool}
     */
    public function exchangeCode(string $code, string $codeVerifier, string $expectedNonce): array
    {
        $discovery = $this->discovery();
        $clientId = trim((string) config('kintare-pelican.oauth_client_id', ''));
        $clientSecret = trim((string) config('kintare-pelican.oauth_client_secret', ''));

        $form = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->callbackUrl(),
            'client_id' => $clientId,
            'code_verifier' => $codeVerifier,
        ];
        if ($clientSecret !== '') {
            $form['client_secret'] = $clientSecret;
        }

        $tokens = Http::timeout(15)
            ->asForm()
            ->acceptJson()
            ->post((string) $discovery['token_endpoint'], $form)
            ->throw()
            ->json();

        if (!is_array($tokens)) {
            throw new RuntimeException('Invalid token response from Kintare.');
        }

        $claims = [];
        if (!empty($tokens['id_token']) && is_string($tokens['id_token'])) {
            $claims = $this->ed25519->verifyJwt($tokens['id_token']);
            if (isset($claims['nonce']) && $claims['nonce'] !== $expectedNonce) {
                throw new RuntimeException('OIDC nonce mismatch.');
            }
            $aud = $claims['aud'] ?? null;
            $audMatches = $aud === $clientId || (is_array($aud) && in_array($clientId, $aud, true));
            if (!$audMatches) {
                throw new RuntimeException('OIDC audience mismatch.');
            }
        }

        if (!empty($tokens['access_token']) && !empty($discovery['userinfo_endpoint'])) {
            $userinfo = Http::timeout(10)
                ->withToken((string) $tokens['access_token'])
                ->acceptJson()
                ->get((string) $discovery['userinfo_endpoint']);

            if ($userinfo->successful() && is_array($userinfo->json())) {
                $claims = array_merge($claims, $userinfo->json());
            }
        }

        $sub = trim((string) ($claims['sub'] ?? ''));
        if ($sub === '') {
            throw new RuntimeException('Kintare identity response is missing subject (sub).');
        }

        $email = isset($claims['email']) && is_string($claims['email']) && trim($claims['email']) !== ''
            ? strtolower(trim($claims['email']))
            : null;
        $username = null;
        foreach (['preferred_username', 'username', 'name'] as $key) {
            if (isset($claims[$key]) && is_string($claims[$key]) && trim($claims[$key]) !== '') {
                $username = trim($claims[$key]);
                break;
            }
        }

        $isAdmin = $this->extractAdminFlag($claims);

        return [
            'sub' => $sub,
            'email' => $email,
            'username' => $username,
            'is_admin' => $isAdmin,
        ];
    }

    /**
     * Link a Kintare identity to an existing Pelican user or resolve/provision a user for login.
     *
     * @param array{sub: string, email: ?string, username: ?string, is_admin: bool} $identity
     */
    public function resolveAndSyncUser(array $identity, ?User $currentUser = null): User
    {
        $existingLink = KintareUserLink::query()
            ->where('kintare_user_id', $identity['sub'])
            ->first();

        if ($currentUser !== null) {
            if ($existingLink !== null && $existingLink->user_id !== $currentUser->id) {
                throw new RuntimeException('This Kintare account is already linked to another Pelican user.');
            }

            $user = $currentUser;
        } elseif ($existingLink !== null && $existingLink->user !== null) {
            $user = $existingLink->user;
        } else {
            $user = $identity['email'] !== null
                ? User::query()->where('email', $identity['email'])->first()
                : null;

            if ($user === null) {
                if (!(bool) config('kintare-pelican.sso_auto_create_users', true)) {
                    throw new RuntimeException('No matching Pelican account exists and auto-registration is disabled.');
                }

                if ($identity['email'] === null) {
                    throw new RuntimeException('Your Kintare account must have a verified email address to create a Pelican user.');
                }

                $baseUsername = preg_replace('/[^a-zA-Z0-9._-]/', '', (string) ($identity['username'] ?? explode('@', $identity['email'])[0])) ?: 'kintare';
                $username = substr($baseUsername, 0, 24);
                while (User::query()->where('username', $username)->exists()) {
                    $username = substr($baseUsername, 0, 18) . '_' . strtolower(Str::random(5));
                }

                $user = new User();
                $user->uuid = (string) Str::uuid();
                $user->username = $username;
                $user->email = $identity['email'];
                $user->password = Hash::make(Str::random(40));
                $user->language = (string) config('app.locale', 'en');
                $user->save();
            }
        }

        KintareUserLink::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'kintare_user_id' => $identity['sub'],
                'kintare_username' => $identity['username'],
                'kintare_email' => $identity['email'],
                'is_kintare_admin' => $identity['is_admin'],
                'linked_at' => now(),
            ]
        );

        if ((bool) config('kintare-pelican.sync_panel_admins', false)) {
            $this->syncAdminRole($user, $identity['is_admin']);
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function extractAdminFlag(array $claims): bool
    {
        if (!empty($claims['is_admin']) || !empty($claims['isAdmin']) || !empty($claims['isSuperAdmin'])) {
            return true;
        }

        $role = strtolower((string) ($claims['role'] ?? $claims['kintare_role'] ?? ''));
        if (in_array($role, ['admin', 'superadmin', 'super_admin'], true)) {
            return true;
        }

        if (isset($claims['roles']) && is_array($claims['roles'])) {
            foreach ($claims['roles'] as $entry) {
                if (is_string($entry) && in_array(strtolower($entry), ['admin', 'superadmin', 'super_admin'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function syncAdminRole(User $user, bool $isKintareAdmin): void
    {
        // Pelican uses Spatie roles (e.g. "Super Admin") and/or legacy root_admin attribute.
        if (method_exists($user, 'assignRole') && method_exists($user, 'removeRole')) {
            try {
                if ($isKintareAdmin && method_exists($user, 'hasRole') && !$user->hasRole('Super Admin')) {
                    $user->assignRole('Super Admin');
                } elseif (!$isKintareAdmin && method_exists($user, 'hasRole') && $user->hasRole('Super Admin')) {
                    $user->removeRole('Super Admin');
                }
            } catch (\Throwable) {
                // Ignore if custom role names are used in this Pelican instance.
            }
        }

        if (array_key_exists('root_admin', $user->getAttributes())) {
            $user->forceFill(['root_admin' => $isKintareAdmin])->save();
        }
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
