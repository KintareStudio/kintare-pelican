# Webhooks

Pelican sends real-time lifecycle webhooks to `{kintare_url}/internal/pelican/webhook` through Laravel's queue (`DispatchKintareWebhookJob`) so Kintare stays in sync without polling.

## Events

| Event | Trigger |
| :--- | :--- |
| `server.created` | A new server is created in Pelican. |
| `server.updated` | Server metadata, limits, or allocations change. |
| `server.status_changed` | A server's install, suspension, or transfer status changes. |
| `server.transferred` | A server finishes transferring to another node. |
| `server.subusers_changed` | A subuser is added, updated, or removed on a server. |
| `server.deleted` | A server is deleted from Pelican. |

## Headers

Every delivery includes these headers:

```http
X-Kintare-Connection-Id: <connection_id>
X-Kintare-Event: server.status_changed
X-Kintare-Delivery: <uuid>
X-Kintare-Timestamp: <unix-seconds>
X-Kintare-Signature: ed25519=<base64url-signature>
```

## Signature verification

The signature is computed over the concatenation of the timestamp and the exact raw JSON body:

```text
message   = "{X-Kintare-Timestamp}.{raw_body}"
signature = base64url_nopad(ed25519_sign(message, pelican_private_key))
```

Kintare verifies the signature with the Ed25519 public key Pelican registered during pairing and rejects timestamps outside the allowed clock skew window.

## Server diagnostics

The server's Kintare page sends the signed `server.diagnostics` operation with the Pelican server identifier and UUID. Accounts responds with the profile attached to that server under the same paired connection. It can authenticate to the saved RCON endpoint or run `rpc.discover` against the saved MSMP endpoint when the server is running. The response omits connector credentials and the RCON check sends no commands.

The page reads the listener settings and startup evidence through Wings. A saved Loki installation and recent Loki startup messages are reported separately. Diagnosis runs on opening the page or after a manual refresh.
