# MyAAC admin character actions

MyAAC-side integration for the paired Canary queue contract is synchronized to the local MyAAC source. It never updates player state directly. Actions stay unavailable until the separate queue connection is configured and Canary's worker is provisioned and explicitly enabled.

## Entry point and files

- Account editor → Characters adds an Actions link to `admin/pages/accounts.php`.
- `admin/pages/character.php` reads one player/account pair, shows online state and lets an admin select delivery or destination.
- `admin/tools/character_action.php` is the JSON API. POST enqueues, GET polls status. It derives actor ID from the authenticated MyAAC session and scopes status queries to that actor.
- `admin/tools/character_actions.js` provides confirmation, async submission/status polling and explicit terminal-result messaging.
- `system/src/Admin/CharacterActionPolicy.php` validates UUID v4, roles, online-only rules, delivery mode, numeric bounds and confirmations.
- `system/src/Admin/PdoCharacterActionQueueGateway.php` calls only the contract procedure and reads only the status view with prepared statements.
- `system/src/Admin/CharacterActionQueueFactory.php` creates a separate queue PDO connection from process environment. This must be a dedicated authenticated database identity.
- `tests/admin_character_actions_test.php` exercises policy and payload validation without connecting to a game DB.
- Contract snapshot: `admin-character-actions-contract.md` and `admin-character-actions.sql`.

## Action rules

- Item grant is available to MyAAC admins. Online targets can use inventory or Inbox; offline targets can only use Inbox. Item ID and quantity are bounded to the Canary contract.
- Teleport and kick require MyAAC super-admin. Both are online-only, and the browser asks for confirmation; the API also requires a confirmation field. Teleport requires a selected existing town or a complete X/Y/Z destination.
- The MyAAC actor is taken from the current authenticated account, never from request input. Canary procedure independently checks its actor/action ACL. The worker rechecks world conditions.
- Every POST requires a session CSRF token even if the site's general CSRF setting is disabled. Status GET requires an authenticated admin and filters by `request_id` plus the session actor.
- Failure logs include the authenticated actor, target, action, request ID and a sanitized reason; they omit item/coordinate payloads and credentials. Unauthenticated requests use actor ID 0.
- Each request uses a browser-generated lowercase UUID v4. A network retry reuses the same UUID for contract idempotency. `indeterminate` and unresolved requests explicitly instruct operators to reconcile in Canary before resubmitting.

## Enabling the queue connection

Feature actions remain unavailable unless the PHP process has all of these environment variables:

- `MYAAC_CHARACTER_ACTIONS_ENABLED=1`
- `MYAAC_CHARACTER_ACTIONS_QUEUE_DSN=mysql:...` (MySQL DSN for the Canary schema)
- `MYAAC_CHARACTER_ACTIONS_QUEUE_USER` (dedicated account with only `EXECUTE` on the procedure and `SELECT` on the view)
- `MYAAC_CHARACTER_ACTIONS_QUEUE_PASSWORD` (secret; set outside tracked files)

Do not put queue credentials into the MyAAC config, PHP source, docs, browser, or command history. The ordinary MyAAC DB identity is not reused for queue access. The Canary worker remains opt-in with `CANARY_ADMIN_CHARACTER_ACTIONS=1` and must run on exactly one Canary instance. Production requires operator approval and integrated QA.

## Validation

Run from the MyAAC root:

```bash
php -l admin/pages/accounts.php
php -l admin/pages/character.php
php -l admin/tools/character_action.php
php -l system/src/Admin/CharacterActionPolicy.php
php -l system/src/Admin/CharacterActionQueueGateway.php
php -l system/src/Admin/PdoCharacterActionQueueGateway.php
php -l system/src/Admin/CharacterActionQueueFactory.php
php tests/admin_character_actions_test.php
```

Candidate validation covers PHP syntax, 27 deterministic policy checks, and JavaScript syntax compilation in Chromium via a temporary static server. It does not call the Canary procedure, change database schema, start the worker or perform live item/teleport/kick actions. Those require the operator to install the paired SQL contract and configure the dedicated environment credential first.
