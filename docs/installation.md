# Installation & Updating

## Requirements

- **Pelican Panel** with Plugin API v1 support.
- **PHP 8.3+** — tested on **PHP 8.3, 8.4, and 8.5**.
- **`ext-sodium`** — required for Ed25519 key generation and signature verification (enabled by default in official PHP and Pelican Docker images).
- Network reachability:
  - Pelican must be able to reach your **Kintare Accounts** URL over HTTPS (for pairing and webhooks).
  - Kintare must be able to reach your **Pelican Panel** URL over HTTPS (for the Bridge API).

## Option A: Install from a release archive (recommended)

1. Download `kintare-pelican.zip` from the [Releases](https://github.com/KintareStudio/kintare-pelican/releases/latest) page.
2. Open Pelican Panel and go to **Admin → Plugins → Import**.
3. Upload `kintare-pelican.zip`.
4. Enable **Kintare Bridge** in the plugins list. Pelican will automatically run the plugin migration (`kintare_server_bindings`).

## Option B: Install manually from source

```bash
cd /var/www/pelican/plugins
git clone https://github.com/KintareStudio/kintare-pelican.git kintare-pelican
```

Then enable **Kintare Bridge** in **Admin → Plugins**.

## Pairing with Kintare

1. In **Kintare Accounts**, create a new Pelican connection (or click **Regenerate pairing token** on an existing one).
2. Copy the one-time token starting with `ktp_pair_`.
3. In Pelican Panel, open **Admin → Plugins → Kintare Bridge → Settings**.
4. Paste the token into the **Pairing Token** field and click **Save**.

Once saved, the plugin automatically configures the Kintare URL, connection ID, and cryptographic keys.

## Plugin settings

Inside **Admin → Plugins → Kintare Bridge → Settings** you can also configure:

- **Sign in with Kintare (SSO)** — enables OIDC login on Pelican's login page (client credentials are auto-provisioned during pairing).
- **Auto-create Pelican users** — automatically provisions a Pelican account on a user's first Kintare sign-in.
- **Sync panel administrators** — keeps Pelican panel admin status aligned with the user's Kintare admin role on sign-in.
- **Default Loki repository** — GitHub repository used when installing `kintare-loki.jar` (defaults to `KintareStudio/Loki`).
- **Show Kintare page on servers** — toggles the **Kintare** tab inside Pelican's server view.

## Updating

Pelican checks `update.json` from the latest GitHub Release automatically. You can update directly from **Admin → Plugins** whenever a new version is published.
