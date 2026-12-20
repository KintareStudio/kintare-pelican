<?php

namespace KintareStudio\KintarePelican\Services;

use Illuminate\Support\Facades\Http;
use KintareStudio\KintarePelican\KintarePelicanPlugin;
use RuntimeException;

class PairingService
{
    public const TOKEN_PREFIX = 'ktp_pair_';

    public function __construct(
        private readonly Ed25519Service $ed25519,
    ) {}

    /**
     * Verify a ktp_pair_<jwt> token via Kintare's JWKS, generate a local Ed25519 keypair,
     * and complete mutual registration with Kintare Accounts.
     *
     * @return array<string, string> Environment variables to persist via EnvironmentWriterTrait
     */
    public function pair(string $rawToken, bool $ssoEnabled = true): array
    {
        $trimmed = trim($rawToken);
        if (!str_starts_with($trimmed, self::TOKEN_PREFIX)) {
            throw new RuntimeException('Pairing token must start with ktp_pair_.');
        }

        $jwt = substr($trimmed, strlen(self::TOKEN_PREFIX));
        $payload = $this->ed25519->verifyJwt($jwt);

        if (($payload['purpose'] ?? null) !== 'pelican_pair') {
            throw new RuntimeException('Token purpose is not pelican_pair.');
        }

        $kintareUrl = rtrim((string) ($payload['iss'] ?? ''), '/');
        $connectionId = (string) ($payload['sub'] ?? '');
        if ($kintareUrl === '' || $connectionId === '') {
            throw new RuntimeException('Pairing token is missing iss or sub claims.');
        }

        $keypair = $this->ed25519->generateKeypair();
        $panelUrl = rtrim((string) config('app.url', ''), '/');
        if ($panelUrl === '') {
            throw new RuntimeException('Pelican APP_URL is not configured.');
        }

        $response = Http::timeout(15)
            ->withHeaders([
                'User-Agent' => 'kintare-pelican/' . KintarePelicanPlugin::VERSION,
                'Accept' => 'application/json',
            ])
            ->post("{$kintareUrl}/internal/pelican/pair", [
                'pairing_token' => $jwt,
                'panel_url' => $panelUrl,
                'public_key' => $keypair['public_key'],
                'plugin_version' => KintarePelicanPlugin::VERSION,
                'sso_enabled' => $ssoEnabled,
            ])
            ->throw()
            ->json();

        if (!is_array($response) || empty($response['paired'])) {
            throw new RuntimeException('Kintare Accounts rejected the pairing handshake.');
        }

        $resolvedKintareUrl = rtrim((string) ($response['kintare_url'] ?? $kintareUrl), '/');
        $resolvedDiscoveryUrl = rtrim((string) ($response['discovery_url'] ?? ''), '/');
        $resolvedWebhookUrl = trim((string) ($response['webhook_url'] ?? "{$resolvedKintareUrl}/internal/pelican/webhook"));
        $resolvedLokiRepo = trim((string) ($response['loki_repository'] ?? config('kintare-pelican.loki_repository', 'KintareStudio/Loki')));
        $resolvedConnector = (string) ($response['auto_configure_connector'] ?? config('kintare-pelican.auto_configure_connector', 'rcon'));

        $env = [
            'KINTARE_PELICAN_CONNECTION_ID' => (string) ($response['connection_id'] ?? $connectionId),
            'KINTARE_PELICAN_KINTARE_URL' => $resolvedKintareUrl,
            'KINTARE_PELICAN_DISCOVERY_URL' => $resolvedDiscoveryUrl,
            'KINTARE_PELICAN_WEBHOOK_URL' => $resolvedWebhookUrl,
            'KINTARE_PELICAN_PRIVATE_KEY' => $keypair['private_key'],
            'KINTARE_PELICAN_PUBLIC_KEY' => $keypair['public_key'],
            'KINTARE_PELICAN_LOKI_REPOSITORY' => $resolvedLokiRepo,
            'KINTARE_PELICAN_AUTO_CONFIGURE_CONNECTOR' => $resolvedConnector,
        ];

        $oauthClientId = trim((string) ($response['oauth_client_id'] ?? ''));
        $oauthClientSecret = trim((string) ($response['oauth_client_secret'] ?? ''));
        if ($oauthClientId !== '') {
            $env['KINTARE_PELICAN_OAUTH_CLIENT_ID'] = $oauthClientId;
            if ($oauthClientSecret !== '') {
                $env['KINTARE_PELICAN_OAUTH_CLIENT_SECRET'] = $oauthClientSecret;
            }
            $env['KINTARE_PELICAN_SSO_ENABLED'] = $ssoEnabled ? 'true' : 'false';
        }

        return $env;
    }
}
