# QA report: Admin MyAAC character actions

Date: 2026-12-01
Environment: isolated `otbr-dev-*` candidate stack, MyAAC at loopback `127.0.0.1:8082`, MySQL on the internal-only Docker network, Canary candidate 3.6.1. The candidate uses its own MySQL and Canary data volumes. No production, MariaDB, or `myaac197-test-db` stack was used.

## Verified

- Docker inspection confirmed the MyAAC candidate has no read-only `/canary` mount; the MyAAC, MySQL, and Canary candidate containers were running without restarts or OOM termination. MyAAC's published port is bound to loopback.
- The Canary schema contains `canary_enqueue_character_action` and the `canary_character_action_status` view.
- `myaac_queue` has only `EXECUTE` on the enqueue procedure and `SELECT` on the status view. `myaac_app` has schema-scoped `ALL PRIVILEGES` on `canary.*`, required by MyAAC's automatic migrations; it is not a global/root grant.
- Canary's loaded `items.xml` defines item 3043 as crystal coin. An authenticated enqueue for the synthetic offline character reached terminal status `succeeded / delivered_inbox`; the corresponding Inbox row contains item 3043, quantity 1. A retry with the same request UUID did not create another item. A separate QA request was then completed and verified, leaving two single-item QA rows in the Inbox.
- The synthetic account and character remain present (one account and one character). The account password was restored from the OpenBot Vault after the test.
- PHP lint passed for the corrected character page, and the policy suite reported 27 checks passed. PHP errors are logged to container stderr with display to the browser disabled.

## Not covered

- Online inventory delivery, full-inventory failure behavior, online kick, and valid/blocked teleport destinations require a connected synthetic player. No game client was opened or used.
- Strict runtime least privilege for `myaac_app` is not established: its schema-scoped migration grant includes DDL. Consider separating one-time migration credentials from runtime DML permissions before production use.

## Test data and changes

The QA flow added two crystal coins to the synthetic character's Inbox. The MyAAC candidate runtime received the page-template `data-enabled` correction from the feature branch. No credentials or secret values are recorded here.
