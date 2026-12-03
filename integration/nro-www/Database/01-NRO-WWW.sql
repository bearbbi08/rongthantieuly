USE rto;

CREATE TABLE IF NOT EXISTS rto_hso_account (
    hso_account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    rto_user_id BIGINT NOT NULL UNIQUE,
    CONSTRAINT fk_rto_hso_account_user FOREIGN KEY (rto_user_id) REFERENCES rto_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_admin (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    enabled TINYINT NOT NULL DEFAULT 1,
    last_login DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_posts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(80) NOT NULL UNIQUE,
    title VARCHAR(180) NOT NULL,
    summary VARCHAR(280) NOT NULL,
    content MEDIUMTEXT NOT NULL,
    category VARCHAR(24) NOT NULL,
    published TINYINT NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX ix_nro_web_posts_public (published, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_downloads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    platform VARCHAR(25) NOT NULL,
    label VARCHAR(120) NOT NULL,
    version VARCHAR(40) NOT NULL DEFAULT '',
    link VARCHAR(2048) NOT NULL,
    guidance VARCHAR(300) NOT NULL DEFAULT '',
    published TINYINT NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX ix_nro_web_downloads_public (published, platform)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_settings (
    setting_key VARCHAR(40) NOT NULL PRIMARY KEY,
    setting_value VARCHAR(1000) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_rate (
    bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX ix_nro_web_rate_expiry (expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS nro_web_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    admin_name VARCHAR(64) NOT NULL,
    action_code VARCHAR(48) NOT NULL,
    target VARCHAR(200) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_item_grant (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    server_id INT NOT NULL,
    player_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    expiry_days SMALLINT UNSIGNED NOT NULL,
    item_locked TINYINT NOT NULL,
    max_stats TINYINT NOT NULL,
    admin_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'bag_full', 'delivered', 'invalid', 'cancelled') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at TIMESTAMP NULL DEFAULT NULL,
    INDEX ix_nro_grant_player (server_id, player_id, status, id),
    INDEX ix_nro_grant_state (server_id, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_coin_rate (
    server_id INT NOT NULL PRIMARY KEY,
    coin_per_pack BIGINT UNSIGNED NOT NULL,
    diamond_per_pack INT UNSIGNED NOT NULL,
    enabled TINYINT NOT NULL DEFAULT 0,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nro_web_coin_exchange (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    server_id INT NOT NULL,
    hso_account_id BIGINT UNSIGNED NOT NULL,
    account_user VARCHAR(80) NOT NULL,
    rto_user_id INT NOT NULL,
    player_id INT NOT NULL,
    player_name VARCHAR(32) NOT NULL,
    packs INT UNSIGNED NOT NULL,
    rate_version INT UNSIGNED NOT NULL,
    coin_per_pack BIGINT UNSIGNED NOT NULL,
    diamond_per_pack INT UNSIGNED NOT NULL,
    coins_spent BIGINT UNSIGNED NOT NULL,
    diamonds INT UNSIGNED NOT NULL,
    balance_after BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at TIMESTAMP NULL DEFAULT NULL,
    INDEX ix_nro_coin_member (server_id, hso_account_id, id),
    INDEX ix_nro_coin_player (server_id, player_id, delivered_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

INSERT IGNORE INTO nro_web_settings (setting_key, setting_value) VALUES
    ('title', 'Rồng Thần Online'),
    ('intro', 'Đăng nhập bằng tài khoản HSO và bắt đầu hành trình với nhân vật của riêng bạn.'),
    ('support', ''),
    ('maintenance', '0'),
    ('maintenance_text', 'Máy chủ đang bảo trì. Hãy xem tin tức để theo dõi cập nhật.');

INSERT IGNORE INTO nro_web_posts (slug, title, summary, content, category, published) VALUES
    ('dang-nhap-tai-khoan-hso', 'Cách đăng nhập bằng tài khoản HSO', 'Dùng tài khoản HSO để đăng nhập Rồng Thần Online và tạo nhân vật ở lần đầu vào game.', 'Nếu đã có tài khoản HSO, bạn có thể dùng tên đăng nhập và mật khẩu đó trong client NRO. Nếu cần đăng ký hoặc đổi mật khẩu, hãy thực hiện trên website HSO.\n\nLần đầu đăng nhập NRO, hãy tạo nhân vật và chọn hành tinh. Lần sau, đăng nhập bằng cùng tài khoản để tiếp tục chơi.', 'guide', 1),
    ('chon-ban-client', 'Tải client theo thiết bị', 'Xem phiên bản cho thiết bị của bạn và địa chỉ máy chủ trong mục Tải game.', 'Vào Tải game để chọn client phù hợp với thiết bị. Mỗi bản do quản trị viên công bố sẽ có liên kết và ghi chú cài đặt riêng.\n\nSau khi vào game, đăng nhập bằng tài khoản HSO rồi kiểm tra nhân vật tại trang Tài khoản.', 'notice', 1);

