-- Execute once in the database containing loyalty_receipts, BEFORE deploying new PHP/1C.
-- MySQL 5.7+. Back up loyalty_receipts first.
CREATE TABLE IF NOT EXISTS loyalty_receipt_history (
  receipt_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  receipt_revision BIGINT UNSIGNED NOT NULL,
  payload_json JSON NOT NULL,
  received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (receipt_guid, receipt_revision),
  KEY ix_receipt_history_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE loyalty_receipts
  ADD COLUMN original_receipt_guid CHAR(36) NULL DEFAULT NULL,
  ADD COLUMN receipt_revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
  ADD INDEX ix_loyalty_receipt_original (original_receipt_guid);
