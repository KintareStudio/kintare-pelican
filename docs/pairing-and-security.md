# Pairing & Security

`kintare-pelican` does not use Pelican Application API keys (`papp_`), Client API keys (`pacc_`), or shared HMAC secrets. Both sides authenticate each other with **Ed25519 asymmetric keys**.

## How pairing works

1. **Kintare generates a short-lived token (`ktp_pair_<jwt>`)** signed with Kintare's `general` Ed25519 private key. The token carries Kintare's base URL (`iss`), the `connection_id` (`sub`), a one-time `jti`, and a short expiration.
2. **You paste the token into Pelican.**
3. **Pelican verifies Kintare** by fetching `{iss}/jwks` and checking the JWT signature, issuer, audience, and expiry.
4. **Pelican generates its own Ed25519 keypair** locally using PHP `ext-sodium`. The private key is encrypted at rest in Pelican's database and never leaves Pelican.
5. **Pelican completes pairing** by calling `POST {iss}/internal/pelican/pair` with the one-time token, Pelican's base URL, and Pelican's public key.
6. **Kintare stores Pelican's public key** and invalidates the pairing token so it cannot be reused.

## Request authentication (Kintare → Pelican)

Every request to `/api/kintare/v1/*` carries a short-lived (60 s) Ed25519 JWT in the `Authorization: Bearer` header.

`VerifyKintareSignature` checks:
- The signature against Kintare's cached JWKS (`{iss}/jwks`, refreshed automatically on key rotation).
- `iss` matches the paired Kintare URL.
- `sub` matches the paired `connection_id`.
- `purpose` equals `pelican_bridge`.
- `method` and `path` match the exact HTTP request.
- `body_sha256` matches the SHA-256 hash of the raw request body.

## Webhook authentication (Pelican → Kintare)

Every webhook sent by `DispatchKintareWebhookJob` is signed with Pelican's Ed25519 private key. Kintare verifies the signature using the public key Pelican registered during pairing. See [Webhooks](webhooks.md) for the exact headers.

## Rotating or revoking a connection

- **To re-pair:** generate a new `ktp_pair_...` token in Kintare and save it in Pelican's plugin settings. Pelican rotates its keypair and replaces the old binding automatically.
- **To disconnect:** delete the connection in Kintare or use **Unpair** in Pelican's plugin settings.
