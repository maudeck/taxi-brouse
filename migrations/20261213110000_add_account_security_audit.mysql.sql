CREATE TABLE IF NOT EXISTS `account_email_status` (
    `user_id` INT NOT NULL,
    `email_verified_at` DATETIME NULL DEFAULT NULL,
    `pending_email` VARCHAR(254) NULL DEFAULT NULL,
    PRIMARY KEY (`user_id`),
    CONSTRAINT `fk_account_email_status_user`
        FOREIGN KEY (`user_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `account_email_status` (`user_id`, `email_verified_at`)
SELECT `id`, `created_at` FROM `utilisateurs`;

CREATE TABLE IF NOT EXISTS `password_reset_requests` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `email_hash` CHAR(64) NOT NULL,
    `requested_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_password_reset_requests_email_time` (`email_hash`, `requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_password_reset_token_hash` (`token_hash`),
    INDEX `idx_password_reset_tokens_user` (`user_id`),
    CONSTRAINT `fk_password_reset_user`
        FOREIGN KEY (`user_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `email_verification_requests` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `requested_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_email_verification_requests_user_time` (`user_id`, `requested_at`),
    CONSTRAINT `fk_email_verification_request_user`
        FOREIGN KEY (`user_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `email_verification_tokens` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `email` VARCHAR(254) NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_email_verification_token_hash` (`token_hash`),
    INDEX `idx_email_verification_tokens_user` (`user_id`),
    CONSTRAINT `fk_email_verification_token_user`
        FOREIGN KEY (`user_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_log` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `actor_id` INT NULL DEFAULT NULL,
    `action` VARCHAR(80) NOT NULL,
    `target_type` VARCHAR(80) NOT NULL,
    `target_id` INT NULL DEFAULT NULL,
    `details` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_audit_log_action_time` (`action`, `created_at`),
    INDEX `idx_audit_log_actor_time` (`actor_id`, `created_at`),
    CONSTRAINT `fk_audit_log_actor`
        FOREIGN KEY (`actor_id`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `reservation_status_history` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `reservation_id` INT NOT NULL,
    `old_status` VARCHAR(32) NOT NULL,
    `new_status` VARCHAR(32) NOT NULL,
    `changed_by_id` INT NULL DEFAULT NULL,
    `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_reservation_status_history_reservation_time` (`reservation_id`, `changed_at`),
    CONSTRAINT `fk_reservation_history_reservation`
        FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reservation_history_user`
        FOREIGN KEY (`changed_by_id`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TRIGGER `trg_audit_user_role_change`
AFTER UPDATE ON `utilisateurs`
FOR EACH ROW
INSERT INTO `audit_log` (`actor_id`, `action`, `target_type`, `target_id`, `details`)
SELECT NULL, 'user_role_changed', 'user', NEW.`id`,
       JSON_OBJECT('old_role', OLD.`role`, 'new_role', NEW.`role`)
WHERE OLD.`role` <> NEW.`role`;
