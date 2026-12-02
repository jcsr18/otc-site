# MyAAC ? Canary ? character actions v1

The MySQL 8 contract is in [admin-character-actions.sql](admin-character-actions.sql). Provision
it explicitly in the game schema and use a dedicated authenticated MyAAC connection
with only EXECUTE on the procedure and SELECT on the view. The regular MyAAC
connection must have no write access to either queue table or ACL and no ability
to redefine the procedure, view or grants. The MyAAC service is trusted to derive
the actor from its authenticated admin session, enforce per-action permission
and CSRF, and scope status reads by actor. The operator maintains the Canary ACL
(actor account ID and action) independently. Do not expose this DB connection
or trust actor IDs received from browser input.

Call canary_enqueue_character_action(request_id, actor_id, target_id, action,
delivery, item_id, quantity, town_id, x, y, z) using prepared parameters.
Use a lowercase UUID v4, a MyAAC account ID and players.id. Supply SQL NULL
for unused fields. grant_item requires inventory or inbox, an item ID, and
quantity (1?1000, subject to one configured item stack or 1 for non-stackables).
teleport requires a town ID or x/y/z. kick has no extra fields. Duplicate UUID
with identical fields is a no-op. Conflicting reuse fails. Expiry is two minutes
from database enqueue time. A lost response can be retried with the same UUID.
Do not reuse or purge UUIDs without a durable tombstone.

Read canary_character_action_status by request_id AND actor_id. Timestamps are
UTC Unix seconds. States are pending, processing, succeeded, rejected and
indeterminate. Result codes: delivered_inventory, delivered_inbox, teleported,
kicked, expired, unauthorized, target_not_found, target_offline, invalid_item,
invalid_quantity, invalid_payload, target_busy, destination_invalid, delivery_refused, teleport_refused,
kick_refused, save_failed and execution_uncertain. On indeterminate, reconcile
the world before considering a new request. Successful online item delivery
means accepted into live game state, with normal Canary save semantics.

The worker is opt-in via CANARY_ADMIN_CHARACTER_ACTIONS=1. Enable on exactly
one Canary instance serving this schema, with no other direct writers of player
state. An interrupted in-flight request is marked indeterminate on the next
worker start and is never replayed. Audit includes actor, target, action, outcome
and timestamps. MyAAC logs the authenticated actor and failed enqueue attempts
(authorization/validation errors never create a pending command).

Production use requires a separate deployment approval and integrated QA.

Deliveries use one free slot and do not merge stacks, so the addition cannot
partially merge before failing. Inbox deposits use the inbox API and honor its
configured item-count cap. Offline delivery requires toggleSaveAsync=false and
refuses characters with an online or dead session.
