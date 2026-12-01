# MyAAC admin character actions

MyAAC integration for the paired Canary queue contract. It never updates player state directly. Actions remain unavailable unless the queue connection is configured and the Canary worker is provisioned and explicitly enabled.

## Entry point and files

- Account editor → Characters adds an Actions link to `admin/pages/accounts.php`.
- `admin/pages/character.php` reads one player/account pair, shows online state and lets an admin select delivery or destination.
- `admin/tools/character_action.php` is the JSON API. POST enqueues; GET polls status. It derives actor ID from the authenticated MyAAC session and scopes status queries to that actor.
- `admin/tools/character_actions.js` provides confirmation, asynchronous submission/status polling and explicit terminal-result messaging.
- `system/src/Admin/CharacterActionPolicy.php` validates UUID v4, roles, online-only rules, delivery mode, numeric bounds and confirmations.
- `system/src/Admin/PdoCharacterActionQueueGateway.php` calls only the contract procedure and reads only the status view with prepared statements.
- `system/src/Admin/CharacterActionQueueFactory.php` creates a separate queue PDO connection from process environment. This must be a dedicated authenticated database identity.
- `tests/admin_character_actions_test.php` exercises policy and payload validation without connecting to a game database.
- Contract snapshot: `admin-character-actions-contract.md` and `admin-character-actions.sql`.

## Action rules

- Item grant is available to MyAAC admins. Online targets can use inventory or Inbox; offline targets can only use Inbox. Item ID and quantity are bounded by the Canary contract.
- Teleport and kick require MyAAC super-admin. Both are online-only and require confirmation in the browser and API. Teleport requires an existing town or a complete X/Y/Z destination.
- The actor comes from the authenticated account, never request input. Canary independently checks its actor/action ACL, and the worker rechecks world conditions.
- Every POST requires a session CSRF token even if the site's general CSRF setting is disabled. Status GET requires an authenticated admin and filters by request ID plus session actor.
- Failure logs include actor, target, action, request ID and a sanitized reason; they omit item/coordinate payloads and credentials. Unauthenticated requests use actor ID 0.
- Each request uses a lowercase UUID v4. A network retry reuses the same UUID for contract idempotency. `indeterminate` requests require reconciliation in Canary before resubmitting.

## Enabling the queue connection

Actions remain unavailable unless the PHP process has all of these environment variables:

- `MYAAC_CHARACTER_ACTIONS_ENABLED=1`
- `MYAAC_CHARACTER_ACTIONS_QUEUE_DSN` (MySQL DSN for the Canary schema)
- `MYAAC_CHARACTER_ACTIONS_QUEUE_USER` (dedicated identity with only `EXECUTE` on the procedure and `SELECT` on the view)
- `MYAAC_CHARACTER_ACTIONS_QUEUE_PASSWORD` (secret; configure outside tracked files)

Do not put queue credentials in MyAAC config, PHP source, documentation, browser storage, or command history. Do not reuse the ordinary MyAAC database identity for queue access. The worker remains opt-in with `CANARY_ADMIN_CHARACTER_ACTIONS=1` and must run on exactly one Canary instance.

## Validation

Run from the MyAAC project root:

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

The policy test suite does not connect to Canary. End-to-end verification should use an isolated QA environment and synthetic accounts/characters to check enqueue, status polling, authorization refusals, and worker outcomes. Do not use live player records for these checks.
