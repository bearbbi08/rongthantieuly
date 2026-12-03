-- Run in the existing NRO database after 01-NRO-WWW.sql.
CREATE TABLE IF NOT EXISTS nro_web_forum_post (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    parent_id BIGINT UNSIGNED DEFAULT NULL,
    author_hso_id BIGINT UNSIGNED NOT NULL,
    author_name VARCHAR(80) NOT NULL,
    anonymous TINYINT NOT NULL DEFAULT 0,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    edited_at TIMESTAMP NULL DEFAULT NULL,
    removed_at TIMESTAMP NULL DEFAULT NULL,
    INDEX ix_forum_thread (server_id, parent_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_forum_like (
    post_id BIGINT UNSIGNED NOT NULL,
    hso_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (post_id, hso_id),
    CONSTRAINT fk_nro_forum_like_post FOREIGN KEY (post_id) REFERENCES nro_web_forum_post (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_shop_offer (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    shop VARCHAR(32) NOT NULL,
    item_id INT NOT NULL,
    currency VARCHAR(12) NOT NULL,
    price INT NOT NULL,
    enabled TINYINT NOT NULL DEFAULT 1,
    UNIQUE KEY uq_web_shop_offer (server_id, shop, item_id, currency)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
