-- Run on the shared MariaDB/MySQL server after NRO's 01-NRO-WWW.sql.
-- Use the existing HSO PHP SQL account and host from HSO's config.php.
GRANT SELECT ON rto.nro_web_coin_rate TO 'hso_web'@'127.0.0.1';
GRANT SELECT, INSERT ON rto.nro_web_coin_exchange TO 'hso_web'@'127.0.0.1';
GRANT SELECT ON rto.rto_hso_account TO 'hso_web'@'127.0.0.1';
GRANT SELECT (id, server, is_lock, lock_time) ON rto.rto_user TO 'hso_web'@'127.0.0.1';
GRANT SELECT (id, user_id, server, is_lock, name, diamond) ON rto.rto_player TO 'hso_web'@'127.0.0.1';
GRANT SELECT (server, user_id, status, type, diamond) ON rto.rto_order TO 'hso_web'@'127.0.0.1';
