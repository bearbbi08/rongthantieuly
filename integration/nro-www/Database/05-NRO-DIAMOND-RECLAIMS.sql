-- Select the database used by the NRO game and website before importing.
CREATE TABLE IF NOT EXISTS nro_web_diamond_reclaim (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    server_id INT NOT NULL,
    order_id BIGINT NOT NULL,
    player_id INT NOT NULL,
    user_id INT NOT NULL,
    player_name VARCHAR(32) NOT NULL,
    amount INT UNSIGNED NOT NULL,
    reason VARCHAR(255) NOT NULL,
    admin_id INT UNSIGNED NOT NULL,
    admin_name VARCHAR(64) NOT NULL,
    status ENUM('pending','applied','insufficient','invalid_order','cancelled') NOT NULL DEFAULT 'pending',
    balance_before INT DEFAULT NULL,
    balance_after INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL DEFAULT NULL,
    INDEX ix_nro_reclaim_player (server_id, player_id, user_id, status, id),
    INDEX ix_nro_reclaim_order (order_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Older builds credited the player and stamped delivered_at without writing a game order.
-- Add completed history only. Existing receipts and all balances stay untouched.
INSERT INTO rto_order
    (server,user_id,type,diamond,coin,status,order_id,order_code,create_time,update_time)
SELECT x.server_id,x.rto_user_id,5,x.diamonds,0,1,x.id,CONCAT('HSO-COIN-',x.id),x.created_at,x.delivered_at
FROM nro_web_coin_exchange x
LEFT JOIN rto_order existing ON existing.type=5 AND existing.order_id=x.id
WHERE x.delivered_at IS NOT NULL AND x.diamonds BETWEEN 1 AND 2147483647
  AND x.id <= 9223372036854775807 AND existing.id IS NULL;
