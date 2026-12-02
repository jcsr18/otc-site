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

## Provisioning and runtime

1. With the site stopped, run the reviewed MyAAC schema setup and migrations as a separate operator job. Use a temporary non-root account scoped to the migration's required objects and privileges. Supply that identity through the job's secret store, then revoke it or drop the temporary account when finished. Keep the job and its configuration outside the site's document root and runtime container.
2. Provision the queue with a database operator using the paired SQL contract. Grant `myaac_app` only the DML required on individual application tables. Exclude the queue tables, ACL, view and procedure. Grant the dedicated queue identity only EXECUTE on enqueue and SELECT on status. Verify using `SHOW GRANTS FOR 'myaac_app'@'<host>'` and the equivalent statement for the queue identity. Check inherited roles as well.
3. Start the web process with the prepared schema, without a startup job that reruns setup or rewrites `config.local.php`. In the local config, include `deploy/myaac-runtime-db.php` after your database defaults. Set `MYAAC_RUNTIME_DB_HOST`, `MYAAC_RUNTIME_DB_NAME` and `MYAAC_RUNTIME_DB_PASSWORD` in the web process. The include selects `myaac_app` and disables automatic migrations. Existing local settings such as the site URL and server path still belong in the local config.

To check the runtime include without connecting to a database:

```sh
MYAAC_RUNTIME_DB_HOST=example.invalid MYAAC_RUNTIME_DB_NAME=example MYAAC_RUNTIME_DB_PASSWORD=fixture php -r 'define("MYAAC", true); require "deploy/myaac-runtime-db.php"; exit($config["database_user"] === "myaac_app" && $config["database_auto_migrate"] === false ? 0 : 1);'
```

### Installation and upgrade procedure

Use a private working directory and a migration configuration outside every served directory. Stop the website and back up the target schema before running the job. On a fresh installation, provision the compatible Canary schema first, then complete MyAAC 1.9.7 setup against it in a separate private staging deployment. Review the installer's changes to shared game tables before proceeding. Importing `install/includes/schema.sql` alone only creates AAC tables and is insufficient to complete installation. On an upgrade, preserve the existing MyAAC schema and its recorded version.

For an installed schema, prepare a private, mode 0600 PHP file setting `$config['installed'] = true`, `server_path`, `database_type` (mysql), `database_host`, `database_port`, `database_name`, `database_user` and `database_password`. Use the temporary non-root migration identity and the correct Canary server data path. Use the target release's committed checkout with Composer dependencies installed:

```sh
sh deploy/myaac-migrate.sh "$PWD" "$PRIVATE_WORKDIR" "$PRIVATE_MIGRATION_CONFIG"
mysql --defaults-extra-file="$PRIVATE_OPERATOR_OPTIONS" --database="$TARGET_SCHEMA" \
  --execute="SELECT value FROM myaac_config WHERE name = 'database_version';"
```

Compare the result against `DATABASE_VERSION` in the target checkout's `common.php`. Do not set the version manually to skip migrations. Using the operator account, revoke the temporary identity and check the app and queue grants described above before starting the website. Configure the web entrypoint to preserve the runtime config and launch PHP without invoking schema setup. The Canary Compose entrypoint that rewrites this file must be adapted separately before using this procedure with Compose.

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
