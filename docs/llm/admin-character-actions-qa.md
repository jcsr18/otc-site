# QA evidence: Admin MyAAC character actions

Date: 2026-12-01

## Result

The isolated DEV end-to-end flow passed for an offline synthetic target. The target was created in a separate disposable account, not the preserved QA account or its character.

- Canary's loaded item data identifies item 3492 as a worm. The MyAAC page enabled the submit button, accepted an Inbox request, and polled the terminal result.
- Canary returned `succeeded / delivered_inbox`; the Inbox row records item 3492, quantity 1. This verifies that the separate queue identity can enqueue and read status while the MyAAC runtime identity lacks direct queue privileges.
- The preserved QA account and its one character remain intact. The disposable QA account/character and its single Inbox item remain in the isolated DEV database as test evidence.
- The feature policy suite reports 34 checks passed; PHP lint passed for the character page.

## Runtime grants

The previous schema-wide grant was removed from `myaac_app`. It now has table-level SELECT/INSERT/UPDATE/DELETE across 69 non-protected Canary base tables; this remains broad DML, but does not grant DDL or schema-wide privileges. It has no grant on the action ACL table, queue table, status view, or enqueue procedure. `myaac_queue` retains only EXECUTE on the procedure and SELECT on the status view.

Using the actual MyAAC runtime connection, a read from `accounts` succeeded. An ACL UPDATE and queue DELETE were denied with MySQL error 1142; executing the queue procedure as `myaac_app` was denied with error 1370. The authenticated UI/API still enqueued the test request and returned its successful status through `myaac_queue`.

The runtime identity no longer has DDL privileges. Future schema migrations need a separate temporary migration identity; no such identity was used in this QA run.

## Limits

Online inventory delivery, full-inventory failure, kick, and valid/blocked teleport destinations remain untested because no synthetic player was connected. No game client or GitHub Actions were used.
