-- Target: u1677858_1c; MySQL 5.7.44
-- Status: applied per user confirmation; live schema not independently queried.
-- Backup: database/backups/2026-12-16_190000/
ALTER TABLE promo_codes ADD COLUMN queue_at DATETIME(6) NULL DEFAULT NULL;
UPDATE promo_codes SET queue_at=created_at WHERE queue_at IS NULL;
ALTER TABLE promo_codes MODIFY COLUMN queue_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), ADD KEY ix_promo_fifo (template_guid,template_version,status,user_id,queue_at,id);
-- On return to free pool set queue_at=CURRENT_TIMESTAMP(6).
-- Existing assignment queries must be changed separately after migration.
