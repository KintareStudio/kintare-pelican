<?php

namespace KintareStudio\KintarePelican\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Ed25519Service
{
    private const JWKS_CACHE_PREFIX = 'kintare-pelican:jwks:';

    /**
     * Generate a fresh Ed25519 keypair encoded as base64url strings.
     *
     * @return array{private_key: string, public_key: string}
     */
    public function generateKeypair(): array
    {
        $pair = sodium_crypto_sign_keypair();
        $secretKey = sodium_crypto_sign_secretkey($pair);
        $publicKey = sodium_crypto_sign_publickey($pair);

        return [
            'private_key' => self::base64UrlEncode($secretKey),
            'public_key' => self::base64UrlEncode($publicKey),
        ];
    }

    /**
     * Sign an arbitrary message with Pelican's base64url-encoded Ed25519 secret key.
     */
    public function signDetached(string $message, string $base64UrlSecretKey): string
    {
        $secretKey = self::base64UrlDecode($base64UrlSecretKey);
        if (strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('Invalid Ed25519 private key length.');
        }

        $signature = sodium_crypto_sign_detached($message, $secretKey);

        return self::base64UrlEncode($signature);
    }

    /**
     * Decode a JWT without verifying its signature yet (used to extract iss/kid before JWKS lookup).
     *
     * @return array{header: array<string, mixed>, payload: array<string, mixed>, signing_input: string, signature: string}
     */
    public function decodeJwtUnverified(string $jwt): array
    {
        $parts = explode('.', trim($jwt));
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed JWT structure.');
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $header = json_decode(self::base64UrlDecode($headerB64), true, 16, JSON_THROW_ON_ERROR);
        $payload = json_decode(self::base64UrlDecode($payloadB64), true, 32, JSON_THROW_ON_ERROR);

        if (!is_array($header) || !is_array($payload)) {
            throw new RuntimeException('Invalid JWT JSON sections.');
        }

        return [
            'header' => $header,
            'payload' => $payload,
            'signing_input' => "{$headerB64}.{$payloadB64}",
            'signature' => self::base64UrlDecode($sigB64),
        ];
    }

    /**
     * Verify an EdDSA (Ed25519) JWT against the issuer's JWKS endpoint.
     * Automatically refreshes the JWKS cache once if an unknown kid is encountered.
     *
     * @return array<string, mixed> Verified JWT payload
     */
    public function verifyJwt(string $jwt, ?string $expectedIssuer = null): array
    {
        $decoded = $this->decodeJwtUnverified($jwt);
        $header = $decoded['header'];
        $payload = $decoded['payload'];

        if (($header['alg'] ?? null) !== 'EdDSA') {
            throw new RuntimeException('Unsupported JWT algorithm; expected EdDSA.');
        }

        $issuer = rtrim((string) ($payload['iss'] ?? ''), '/');
        if ($issuer === '' || !filter_var($issuer, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('JWT is missing a valid iss claim.');
        }

        if ($expectedIssuer !== null && rtrim($expectedIssuer, '/') !== $issuer) {
            throw new RuntimeException('JWT issuer does not match configured Kintare URL.');
        }

        $now = time();
        if (isset($payload['exp']) && is_numeric($payload['exp']) && ((int) $payload['exp'] + 30) < $now) {
            throw new RuntimeException('JWT has expired.');
        }
        if (isset($payload['nbf']) && is_numeric($payload['nbf']) && ((int) $payload['nbf'] - 30) > $now) {
            throw new RuntimeException('JWT is not valid yet.');
        }

        $kid = isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : null;
        $publicKey = $this->resolveEd25519PublicKey($issuer, $kid, false)
            ?? $this->resolveEd25519PublicKey($issuer, $kid, true);

        if ($publicKey === null) {
            throw new RuntimeException('No matching Ed25519 public key found in Kintare JWKS.');
        }

        if (strlen($decoded['signature']) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new RuntimeException('Invalid Ed25519 signature length.');
        }

        if (!sodium_crypto_sign_verify_detached($decoded['signature'], $decoded['signing_input'], $publicKey)) {
            throw new RuntimeException('Ed25519 JWT signature verification failed.');
        }

        return $payload;
    }

    private function resolveEd25519PublicKey(string $issuer, ?string $kid, bool $forceRefresh): ?string
    {
        $cacheKey = self::JWKS_CACHE_PREFIX . hash('sha256', $issuer);
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        /** @var array<int, array<string, mixed>> $keys */
        $keys = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($issuer): array {
            $candidates = ["{$issuer}/jwks", "{$issuer}/.well-known/jwks.json"];
            foreach ($candidates as $url) {
                $response = Http::timeout(10)
                    ->withHeaders(['User-Agent' => 'kintare-pelican/1.0'])
                    ->get($url);

                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json['keys'] ?? null)) {
                        return $json['keys'];
                    }
                }
            }

            throw new RuntimeException("Unable to fetch JWKS from {$issuer}.");
        });

        foreach ($keys as $jwk) {
            if (($jwk['kty'] ?? null) !== 'OKP' || ($jwk['crv'] ?? null) !== 'Ed25519') {
                continue;
            }
            if ($kid !== null && ($jwk['kid'] ?? null) !== $kid) {
                continue;
            }
            if (empty($jwk['x']) || !is_string($jwk['x'])) {
                continue;
            }

            $raw = self::base64UrlDecode($jwk['x']);
            if (strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                return $raw;
            }
        }

        return null;
    }

    public static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $encoded): string
    {
        $padded = strtr($encoded, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod !== 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }

        $decoded = base64_decode($padded, true);
        if ($decoded === false) {
            throw new RuntimeException('Invalid base64url encoding.');
        }

        return $decoded;
    }
}
