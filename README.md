# Kintare Bridge for Pelican Panel (`kintare-pelican`)

Native [Pelican Panel](https://pelican.dev) plugin that replaces dual Application + Client API keys and polling with a single-secret bridge API, real-time signed lifecycle webhooks, native Loki agent installation, and automatic Minecraft RCON / Management Server configuration.

## Features

- **Single-secret authenticated API** (`/api/kintare/v1/*`): supports both `Authorization: Bearer <secret>` and replay-protected HMAC-SHA256 (`X-Kintare-Timestamp` + `X-Kintare-Signature`).
- **One-call Discovery**: returns nodes (with real memory/disk overallocation capacity and free allocations) and eggs (variables + docker images) in one request.
- **Full Server & Wings Control**: create/provision, bind/unbind, live Wings state, power signals, console commands, build limits, startup edits, node transfers, and file management (`list`, `contents`, `write`, `delete`, `pull`, `compress`, `decompress`).
- **Native Loki Installer**: downloads the latest release from `KintareStudio/Loki`, verifies SHA-256, writes `kintare-loki.jar` to Wings, and patches the server startup flags cleanly.
- **Automatic Live Connector Setup**: assigns a secondary allocation (if needed) and writes `server.properties` for either **RCON** or **Management Server (1.21.9+)** automatically.
- **Real-Time Signed Webhooks**: queued `ServerObserver` events (`server.created`, `server.updated`, `server.status_changed`, `server.transferred`, `server.deleted`) signed with `X-Kintare-Webhook-Signature`.
- **Filament Server UI**: dedicated **Kintare** page inside each server in Pelican Panel with 1-click Loki installation and connector configuration.

## Installation

1. Download `kintare-pelican.zip` from the [latest release](https://github.com/KintareStudio/kintare-pelican/releases/latest) (or copy this folder into `/var/www/pelican/plugins/kintare-pelican`).
2. In Pelican Panel, open **Admin → Plugins → Import**, upload `kintare-pelican.zip`, and enable **Kintare Bridge**.
3. Open **Settings** on the plugin and configure:
   - **Kintare Accounts URL** (and optional **Discovery URL**)
   - **Bridge API Secret** (min 24 chars)
   - **Webhook Endpoint URL** & optional **Webhook Signing Secret**

## Bridge API (`/api/kintare/v1`)

| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/health` | Plugin status, version, and active defaults |
| `GET` | `/discovery` | Nodes with capacity/free allocations + eggs/variables |
| `GET` | `/servers` | List servers (`?bound_only=1` for Kintare-linked servers) |
| `POST` | `/servers` | Provision a new server (and optionally bind to Kintare atomically) |
| `GET` | `/servers/{server}` | Server details, allocations, binding, and live Wings state |
| `POST` / `DELETE` | `/servers/{server}/bind` | Link or unlink a server with a Kintare server profile ID |
| `POST` | `/servers/{server}/power` | Send `start`, `stop`, `restart`, or `kill` to Wings |
| `POST` | `/servers/{server}/command` | Send a console command via Wings |
| `PATCH` | `/servers/{server}/build` | Update RAM/CPU/disk/allocations |
| `PATCH` | `/servers/{server}/startup` | Update startup command, image, egg, or variables |
| `POST` / `DELETE` | `/servers/{server}/transfer` | Start or cancel a node transfer |
| `POST` | `/servers/{server}/loki` | Install/update `kintare-loki.jar` and patch startup |
| `POST` | `/servers/{server}/connector` | Auto-configure RCON or Management Server in `server.properties` |
| `GET` / `POST` | `/servers/{server}/files/{list,contents,write,delete,pull,compress,decompress}` | Direct Wings file operations |

`{server}` accepts numeric Pelican `id`, short `identifier`, full `uuid`, or `external_id`.

### HMAC Request Signing

```text
canonical = "{timestamp}\n{METHOD}\n{/api/kintare/v1/...}\n{raw_body}"
X-Kintare-Timestamp: <unix-seconds>
X-Kintare-Signature: sha256=<hmac_sha256_hex(canonical, api_secret)>
```

### Webhook Signature Verification

```text
X-Kintare-Event: server.status_changed
X-Kintare-Delivery: <uuid>
X-Kintare-Timestamp: <unix-seconds>
X-Kintare-Webhook-Signature: sha256=<hmac_sha256_hex("{timestamp}.{raw_body}", webhook_secret)>
```

## License

MIT — see [LICENSE](LICENSE).
