-- Install explicitly using a dedicated database operator, never from MyAAC.
CREATE TABLE canary_character_action_acl (
  actor_id INT UNSIGNED NOT NULL,
  action ENUM('grant_item','teleport','kick') NOT NULL,
  PRIMARY KEY (actor_id, action)
) ENGINE=InnoDB;

CREATE TABLE canary_character_actions (
  request_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
  actor_id INT UNSIGNED NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  action ENUM('grant_item','teleport','kick') NOT NULL,
  delivery ENUM('inventory','inbox') NULL,
  item_id SMALLINT UNSIGNED NULL,
  quantity SMALLINT UNSIGNED NULL,
  town_id INT UNSIGNED NULL,
  x SMALLINT UNSIGNED NULL,
  y SMALLINT UNSIGNED NULL,
  z TINYINT UNSIGNED NULL,
  status ENUM('pending','processing','succeeded','rejected','indeterminate') NOT NULL DEFAULT 'pending',
  result_code VARCHAR(40) NULL,
  claim_token CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  created_at BIGINT UNSIGNED NOT NULL,
  expires_at BIGINT UNSIGNED NOT NULL,
  finished_at BIGINT UNSIGNED NULL,
  KEY pending_order (status, created_at, request_id)
) ENGINE=InnoDB;

CREATE SQL SECURITY DEFINER VIEW canary_character_action_status AS
SELECT request_id, actor_id, target_id, action, status, result_code, created_at, expires_at, finished_at
FROM canary_character_actions;

DELIMITER //
CREATE PROCEDURE canary_enqueue_character_action(
  IN p_request VARCHAR(128), IN p_actor BIGINT, IN p_target BIGINT,
  IN p_action VARCHAR(32), IN p_delivery VARCHAR(32), IN p_item BIGINT,
  IN p_quantity BIGINT, IN p_town BIGINT, IN p_x BIGINT, IN p_y BIGINT, IN p_z BIGINT
)
SQL SECURITY DEFINER
BEGIN
  IF p_request IS NULL OR OCTET_LENGTH(p_request) <> 36 OR NOT REGEXP_LIKE(p_request, '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
    OR p_actor IS NULL OR p_actor NOT BETWEEN 1 AND 4294967295
    OR p_target IS NULL OR p_target NOT BETWEEN 1 AND 2147483647
    OR NOT COALESCE((
      (BINARY p_action = 'grant_item' AND BINARY p_delivery IN ('inventory','inbox')
        AND p_item BETWEEN 1 AND 65535 AND p_quantity BETWEEN 1 AND 1000
        AND p_town IS NULL AND p_x IS NULL AND p_y IS NULL AND p_z IS NULL)
      OR (BINARY p_action = 'teleport' AND p_delivery IS NULL AND p_item IS NULL AND p_quantity IS NULL AND
        ((p_town BETWEEN 1 AND 4294967295 AND p_x IS NULL AND p_y IS NULL AND p_z IS NULL)
         OR (p_town IS NULL AND p_x BETWEEN 1 AND 65534 AND p_y BETWEEN 1 AND 65534 AND p_z BETWEEN 0 AND 15)))
      OR (BINARY p_action = 'kick' AND p_delivery IS NULL AND p_item IS NULL AND p_quantity IS NULL
        AND p_town IS NULL AND p_x IS NULL AND p_y IS NULL AND p_z IS NULL)
    ), 0)
  THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'invalid_payload';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM canary_character_action_acl WHERE actor_id=p_actor AND action=p_action)
  THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'unauthorized';
  END IF;

  INSERT INTO canary_character_actions
    (request_id,actor_id,target_id,action,delivery,item_id,quantity,town_id,x,y,z,created_at,expires_at)
  VALUES (p_request,p_actor,p_target,p_action,p_delivery,p_item,p_quantity,p_town,p_x,p_y,p_z,
    UNIX_TIMESTAMP(),UNIX_TIMESTAMP()+120)
  ON DUPLICATE KEY UPDATE request_id=request_id;

  IF NOT EXISTS (SELECT 1 FROM canary_character_actions WHERE request_id=p_request
    AND actor_id=p_actor AND target_id=p_target AND action=p_action AND delivery <=> p_delivery
    AND item_id <=> p_item AND quantity <=> p_quantity AND town_id <=> p_town
    AND x <=> p_x AND y <=> p_y AND z <=> p_z)
  THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'idempotency_conflict';
  END IF;
END//
DELIMITER ;
