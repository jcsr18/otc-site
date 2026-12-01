# MyAAC admin character actions

This documentation covers the MyAAC integration with the Canary character-action queue. Online-player state is changed only by the Canary worker; MyAAC validates and enqueues requests, then reports their status.

## Architecture

- Account editor → Characters links to the character action page.
- The MyAAC endpoint derives the actor from the authenticated admin session, applies per-action authorization and CSRF checks, validates the payload, and enqueues through the queue procedure.
- The browser submits requests asynchronously and polls the status view, scoped to the request ID and actor. It reports pending, success, rejection, expiration, and indeterminate outcomes.
- The Canary worker independently checks its actor/action ACL and game conditions before applying an action.

## Safety and operations

- Provision the SQL objects from [admin-character-actions.sql](admin-character-actions.sql) through a reviewed database operation. Do not run the MyAAC installer or automatic migrations against the Canary game schema.
- Give the MyAAC queue connection a dedicated database identity with only `EXECUTE` on the enqueue procedure and `SELECT` on the status view. Keep queue credentials outside tracked files.
- Keep the Canary worker opt-in and enable it on exactly one instance serving the schema. Maintain the actor/action ACL on the Canary side.
- Do not write player state directly from MyAAC. Treat an indeterminate request as requiring reconciliation in the game before any retry.

## Validation scope

The policy tests validate payload and authorization rules without connecting to the game database. End-to-end checks must use an isolated QA environment and synthetic accounts/characters; verify enqueue, status polling, allowed and rejected actions, and worker outcomes. Do not use live player records for QA.

## References

- [MyAAC implementation and configuration](admin-character-actions-myAAC.md)
- [Canary queue contract](admin-character-actions-contract.md)
- [SQL contract definition](admin-character-actions.sql)
