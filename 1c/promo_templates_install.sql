-- Run once in u1677858_1c.
CREATE TABLE IF NOT EXISTS promo_templates (
  template_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  is_active TINYINT UNSIGNED NOT NULL DEFAULT 0,
  auto_replenish TINYINT UNSIGNED NOT NULL DEFAULT 0,
  min_stock INT UNSIGNED NOT NULL DEFAULT 0,
  target_stock INT UNSIGNED NOT NULL DEFAULT 0,
  current_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
  active_version BIGINT UNSIGNED NULL DEFAULT NULL,
  revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS promo_template_versions (
  template_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  template_version BIGINT UNSIGNED NOT NULL,
  metadata_json MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  metadata_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (template_guid,template_version),
  CONSTRAINT fk_promo_template_versions_template FOREIGN KEY (template_guid)
    REFERENCES promo_templates(template_guid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE promo_codes
  ADD COLUMN template_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  ADD COLUMN template_version BIGINT UNSIGNED NULL DEFAULT NULL,
  ADD INDEX ix_promo_template_stock (template_guid,template_version,status,user_id);
