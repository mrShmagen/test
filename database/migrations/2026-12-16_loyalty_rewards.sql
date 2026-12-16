-- Target: u1677858_pivland_app; MySQL 5.7.44
-- Status: applied per user confirmation; live schema not independently queried.
-- Backup: database/backups/2026-12-16_200000/
ALTER TABLE loyalty_levels ADD COLUMN gift_template_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;
CREATE TABLE loyalty_reward_claims (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT NOT NULL,
  level_id INT NOT NULL,
  category_id INT NOT NULL,
  threshold DECIMAL(12,3) NOT NULL,
  promo_code VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  status ENUM('issued','revoked','used','expired') NOT NULL DEFAULT 'issued',
  issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  KEY ix_reward_user_level (user_id,level_id,status),
  KEY ix_reward_code (promo_code,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Serialize issuance/revocation using the existing users row FOR UPDATE in the same cross-schema transaction.
-- A revoked claim is retained for audit; a used or expired claim prevents repeated issuance.
