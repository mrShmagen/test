-- Run once in u1677858_1c. NULL means no exclusions (legacy compatible).
ALTER TABLE promo_codes ADD COLUMN excluded_product_guids MEDIUMTEXT CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL;
