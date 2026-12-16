-- Target: u1677858_pivland_app (MySQL 5.7)
-- Status: applied per user confirmation 2026-12-16; live schema not independently queried.
-- Backup: database/backups/2026-12-16_180000/
-- Preflight: must return no rows; do not delete duplicates automatically.
SELECT source, reference, category_id, COUNT(*) AS duplicates
FROM loyalty_purchases WHERE reference IS NOT NULL
GROUP BY source, reference, category_id HAVING COUNT(*) > 1;
-- Execute only after preflight is clear.
ALTER TABLE loyalty_purchases
  ADD UNIQUE KEY uq_loyalty_purchase_reference (source, reference, category_id);
-- Activation is deliberately disabled until a start date is configured.
-- Rollback of index only: ALTER TABLE loyalty_purchases DROP INDEX uq_loyalty_purchase_reference;
