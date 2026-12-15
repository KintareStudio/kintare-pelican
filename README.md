# Kintare Bridge for Pelican Panel

Connect your [Pelican Panel](https://pelican.dev) to **Kintare Accounts** and **Kintare Realms** without juggling API keys or manual server configuration.

Paste one pairing token from Kintare into Pelican, and the two platforms connect automatically using Ed25519 keys.

## What it does

- **One-step pairing** — paste a single `ktp_pair_...` token in Pelican's plugin settings. No Application API keys, Client API keys, or manual URLs.
- **Sign in with Kintare & role sync** — adds a **Sign in with Kintare** button to Pelican's login page (auto-configured during pairing), links Pelican users to Kintare accounts, and can optionally sync Kintare admins as Pelican panel administrators.
- **Manage Pelican permissions from Kintare** — grant, customize, or revoke Pelican subuser permissions (console, power, files, backups, startup) directly from Kintare Accounts.
- **Full server management** — Kintare can create, start, stop, transfer, delete, and manage files on your Minecraft servers directly through Pelican and Wings.
- **Automatic Loki & connector setup** — installs `kintare-loki.jar`, configures startup flags, and sets up RCON or Minecraft's Management Server (`1.21.9+`) in `server.properties`.
- **Real-time updates** — sends signed webhooks to Kintare whenever a server or its subusers change.
- **Built-in server page** — adds a **Kintare** tab inside each server in Pelican Panel (optional, can be hidden in settings).

## Requirements

- **Pelican Panel** (Plugin API v1)
- **PHP 8.3, 8.4, or 8.5** with the `sodium` extension enabled (included by default in standard PHP builds)
- A running **Kintare Accounts** instance

## Quick start

1. Download `kintare-pelican.zip` from the [latest release](https://github.com/KintareStudio/kintare-pelican/releases/latest).
2. In Pelican Panel, go to **Admin → Plugins → Import**, upload `kintare-pelican.zip`, and enable **Kintare Bridge**.
3. In **Kintare Accounts**, open your **Servers / Pelican** settings and generate a new pairing token (`ktp_pair_...`).
4. Back in Pelican, open **Admin → Plugins → Kintare Bridge → Settings**, paste the token, and click **Save**.

Pelican will verify Kintare, generate its own Ed25519 keypair, and complete the connection automatically.

## Documentation

- [Installation & Updating](docs/installation.md) — installing from a release archive or source, requirements, and troubleshooting.
- [Pairing & Security](docs/pairing-and-security.md) — how mutual Ed25519 authentication works and how to rotate or revoke a connection.
- [Bridge API Reference](docs/bridge-api.md) — endpoints exposed under `/api/kintare/v1/*`.
- [Webhooks](docs/webhooks.md) — server lifecycle events sent from Pelican to Kintare.

## License

MIT — see [LICENSE](LICENSE).
