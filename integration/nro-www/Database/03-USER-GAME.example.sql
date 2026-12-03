-- Run as a MariaDB/MySQL administrator after importing the rto database.
-- Replace the sample password before execution.
CREATE USER IF NOT EXISTS 'nro_game'@'127.0.0.1'
    IDENTIFIED BY 'THAY_MAT_KHAU_DB_GAME_NRO';

GRANT SELECT, INSERT, UPDATE, DELETE ON rto.* TO 'nro_game'@'127.0.0.1';
