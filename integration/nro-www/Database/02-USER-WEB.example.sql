-- Run as a MariaDB/MySQL administrator after 01-NRO-WWW.sql.
-- Replace the sample password before execution.
CREATE USER IF NOT EXISTS 'nro_web'@'127.0.0.1'
    IDENTIFIED BY 'THAY_MAT_KHAU_DB_WEB_NRO';

GRANT SELECT, INSERT, UPDATE ON rto.nro_web_admin TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON rto.nro_web_posts TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON rto.nro_web_downloads TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON rto.nro_web_settings TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON rto.nro_web_rate TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT ON rto.nro_web_audit TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE (status) ON rto.nro_web_item_grant TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON rto.nro_web_coin_rate TO 'nro_web'@'127.0.0.1';
GRANT SELECT ON rto.nro_web_coin_exchange TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE (status, processed_at) ON rto.nro_web_diamond_reclaim TO 'nro_web'@'127.0.0.1';
GRANT SELECT ON rto.rto_hso_account TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id, server, role_id, is_lock, lock_time), UPDATE (is_lock, lock_time)
    ON rto.rto_user TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id, user_id, server, name, gender, power_info, diamond, ruby, xu, is_lock, is_online, create_time, login_time), UPDATE (is_lock)
    ON rto.rto_player TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id, user_id, server, diamond, coin, status, type, create_time, order_id)
    ON rto.rto_order TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id, name, type, is_up, max_quantity) ON rto.rto_item_template TO 'nro_web'@'127.0.0.1';
GRANT SELECT (id, name) ON rto.rto_task TO 'nro_web'@'127.0.0.1';
GRANT SELECT ON rto.rto_gift_code_history TO 'nro_web'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE (expiry_time) ON rto.rto_gift_code TO 'nro_web'@'127.0.0.1';
