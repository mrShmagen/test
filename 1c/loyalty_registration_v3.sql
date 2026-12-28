-- MySQL 5.7. Run once in the TEST loyalty database used by cashier APIs.
-- Pause issuance and redemption during coordinated rollout.
ALTER TABLE loyalty_link_codes ADD COLUMN shop_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL;
CREATE TABLE IF NOT EXISTS loyalty_link_global_limit (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 window_started DATETIME NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;
-- Existing account/card bindings and consumed audit entries are untouched.
-- Six-digit outstanding codes must be reissued using the v3 format.
DELETE FROM loyalty_link_codes WHERE consumed_at IS NULL;
