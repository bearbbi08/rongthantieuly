USE `rto`;

CREATE TABLE IF NOT EXISTS `rto_hso_account` (
    `hso_account_id` BIGINT UNSIGNED NOT NULL,
    `rto_user_id` BIGINT NOT NULL,
    PRIMARY KEY (`hso_account_id`),
    UNIQUE KEY `uq_rto_hso_account_user` (`rto_user_id`),
    CONSTRAINT `fk_rto_hso_account_user`
        FOREIGN KEY (`rto_user_id`) REFERENCES `rto_user` (`id`)
) ENGINE=InnoDB;
