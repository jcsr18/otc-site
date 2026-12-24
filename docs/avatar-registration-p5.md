# MyAAC registration candidate for card #8

The profile is disabled unless the private MyAAC configuration sets
`avatar_registration.enabled` to boolean `true`. The candidate is for a
disposable database and a simulated mail transport. It requires a paired Go
service and its additive registration schema. Keep the Web PHP process on
read-only game tables. Grant it SELECT on `v_avatar_registration_accounts`,
which exposes only account IDs provisioned through P5.

Private configuration keys under `avatar_registration`:

| Key | Value |
| --- | --- |
| `enabled` | Boolean false by default |
| `origin` | Private HTTPS origin, with no path or credentials |
| `ca` | Path to the private CA certificate |
| `certificate` | Path to the MyAAC client certificate |
| `private_key` | Path to the restricted client private key |
| `confirmation_key` | Stable, random 32-byte secret encoded in lowercase hex |
| `delivery_directory` | Web-process-writable directory outside the site root, inaccessible to other users |

Maintain the confirmation secret for the service's replay window. The delivery
directory should be private, shared by the site's workers on the same host,
and backed by a filesystem honoring advisory locks. Retain delivery markers
for at least 24 hours. Do not record POST bodies, authorization material or
verification links in request logging or traces.

The account form uses one key per form, held in the session for retries. The
service returns the verification code only after committing the account and
avatar. MyAAC sends the message then records delivery under a lock. If sending
fails, resubmit the same form and credentials to recover the committed result
and retry delivery. After expiration or session loss, reissuing a confirmation
needs a separate service policy. SMTP may accept mail even when PHP sees a
timeout. The file marker deduplicates completed sends; a provider with its own
idempotency key is needed to guarantee delivery exactly once.

The verification link carries the code in the browser fragment. Selecting
Verify Email posts it with CSRF protection. A separate HMAC-derived request key
allows safe replays from different browsers. The page does not put the code
in the HTTP request URL. Existing legacy confirmation links keep their route.

P5 accounts sign into MyAAC with the Go Argon2id password hash after verification.
Legacy account creation, verification and password checks keep their original
paths when the profile is disabled. For active P5 accounts the legacy password
and email changes, recovery, and direct character creation/deletion are
unavailable until the game service offers the matching operations.

## Cat?logos p?blicos da base inicial

Com o perfil P5 ativo, as p?ginas nativas de magias, criaturas, monstros
e casas respondem HTTP 404, inclusive por endere?o direto. Os atalhos
nativos correspondentes s?o ocultados nos menus sem editar os registros.
Ao desativar o perfil, p?ginas e atalhos voltam a aparecer. P?ginas de
plugins e links personalizados continuam sob a configura??o de cada site.
