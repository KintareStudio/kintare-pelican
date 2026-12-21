# Bridge API Reference

All endpoints are mounted under `/api/kintare/v1` and require a valid Ed25519 bearer token from the paired Kintare instance (see [Pairing & Security](pairing-and-security.md)).

Wherever `{server}` appears, Pelican accepts any of:
- Numeric server `id`
- Short `identifier`
- Full `uuid`
- `external_id`

## Health & Discovery

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/health` | Plugin version, pairing status, and active defaults. |
| `GET` | `/discovery` | Lists nodes (with real memory/disk capacity and free allocations) and eggs (variables and Docker images) in a single call. |
| `GET` | `/users/links` | Lists all Pelican users linked to Kintare accounts. |

## Servers

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/servers` | List servers. Pass `?bound_only=1` to return only servers linked to Kintare. |
| `POST` | `/servers` | Create a new server and optionally bind it to a Kintare server ID atomically. |
| `GET` | `/servers/{server}` | Server details, allocations, Kintare binding, and live Wings status. |
| `DELETE` | `/servers/{server}` | Delete a server from Pelican and remove its Kintare binding. |
| `POST` | `/servers/{server}/bind` | Link a Pelican server to a Kintare server profile ID. |
| `DELETE` | `/servers/{server}/bind` | Unlink a Pelican server from Kintare without deleting it. |

## Power, Console & Configuration

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `POST` | `/servers/{server}/power` | Send `start`, `stop`, `restart`, or `kill` to Wings. |
| `POST` | `/servers/{server}/command` | Execute a console command on the running server. |
| `PATCH` | `/servers/{server}/build` | Update RAM, CPU, disk, swap, IO, or allocation limits. |
| `PATCH` | `/servers/{server}/startup` | Update startup command, Docker image, egg, or environment variables. |
| `POST` | `/servers/{server}/transfer` | Start a node transfer. |
| `DELETE` | `/servers/{server}/transfer` | Cancel an in-progress node transfer. |

## Subusers & Permissions

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/servers/{server}/subusers` | List current server subusers (with linked `kintare_user_id`), permission presets, and available permissions. |
| `PUT` | `/servers/{server}/subusers` | Add or update a subuser's permissions by `kintare_user_id` or `email` using a preset (`manager`, `operator`, `console`, `files`, `viewer`) or explicit `permissions[]`. |
| `DELETE` | `/servers/{server}/subusers/{target}` | Remove a subuser by `kintare_user_id`, numeric Pelican `user_id`, or `email`. |

## Kintare Automation

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `POST` | `/servers/{server}/loki` | Download the latest `kintare-loki.jar`, verify SHA-256, upload to Wings, and patch startup flags. |
| `POST` | `/servers/{server}/connector` | Write RCON or Management Server (`1.21.9+`) settings into `server.properties`. Internal by default: no allocation is attached and the port is never published. Pass `expose: true` to keep the legacy dedicated, published allocation. |
| `POST` | `/servers/{server}/rcon` | Run a console command through Wings and return the lines it printed (`command`, optional `wait_ms`). RCON-equivalent without exposing any port. `409` if the server is not running. |
| `GET` | `/servers/{server}/players` | Online players (`name`, `uuid`), count and max, read from `list uuids`. `409` if the server is not running. |
| `GET` | `/servers/{server}/whitelist` | Current `whitelist.json` entries. |
| `PATCH` | `/servers/{server}/whitelist` | Body `{uuid, name, allowed, manage_capacity?}`. Updates one profile by UUID, preserves other entries, reloads the whitelist when running, and verifies the resulting file. With `manage_capacity`, stages `max-players` in multiples of ten when needed. |
| `PUT` | `/servers/{server}/whitelist` | Body `{players:[{name,uuid}], enforce}`. Running server: diffs against `whitelist.json` and issues `whitelist add/remove` (+ `on`, `reload`); stopped server: writes the file. Always re-reads `whitelist.json` and returns `verified`, `missing`, `extra`. `409` when the file does not match the request. |

## Wings File Operations

File operations use the server's Wings node. The transfer URL endpoints return
`{url}` with a signed URL valid for up to 15 minutes. Request a fresh URL for
each transfer.

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/servers/{server}/files/list` | List files in a directory (`?directory=/`). |
| `GET` | `/servers/{server}/files/contents` | Read a text file (`?file=/ops.json`). |
| `POST` | `/servers/{server}/files/write` | Write file contents. |
| `POST` | `/servers/{server}/files/download` | Issue a signed Wings download URL scoped to `file`. |
| `POST` | `/servers/{server}/files/upload-url` | Issue a signed Wings upload URL for the linked server. Send files to Wings as multipart `files` fields. |
| `POST` | `/servers/{server}/files/upload` | Write binary content (`file`, `content_base64`, max 5 MiB). |
| `POST` | `/servers/{server}/files/delete` | Delete files or folders. |
| `POST` | `/servers/{server}/files/pull` | Download a remote URL directly onto the server. |
| `POST` | `/servers/{server}/files/compress` | Create an archive from selected files. |
| `POST` | `/servers/{server}/files/decompress` | Extract an archive on the server. |
