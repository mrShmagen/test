-- Подготовлено 27.12.2026. Целевая база сайта из DB_NAME; проверить её точное имя до ручного запуска. Не применено. API 1С использует существующее поле lottery_items_json, DDL обмена не меняется.
-- MySQL 5.7; site schema only. No production data changes besides creating empty tables and a disabled default.
CREATE TABLE IF NOT EXISTS referral_members (
    user_id INT NOT NULL PRIMARY KEY,
    sponsor_id INT DEFAULT NULL,
    invite_code CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    joined_at DATETIME NOT NULL,
    UNIQUE KEY referral_code (invite_code), KEY referral_sponsor (sponsor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS referral_configs (
    effective_month DATE NOT NULL PRIMARY KEY,
    config_json TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS referral_intervals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    started_at DATETIME NOT NULL,
    ended_at DATETIME DEFAULT NULL,
    KEY referral_interval (started_at,ended_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS referral_transfers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    month_start DATE NOT NULL,
    user_id INT NOT NULL,
    amount_cents BIGINT NOT NULL,
    external_reference VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    admin_id INT NOT NULL,
    recorded_at DATETIME NOT NULL,
    UNIQUE KEY referral_transfer_ref (external_reference), KEY referral_transfer_member (month_start,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO settings(setting_key,setting_value) VALUES ('cabinet_referrals_enabled','0');
