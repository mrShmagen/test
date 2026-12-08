-- Run once in u1677858_1c before API v6.
ALTER TABLE promo_codes ADD COLUMN reserved_gift_quantity DECIMAL(10,3) NULL DEFAULT NULL;
