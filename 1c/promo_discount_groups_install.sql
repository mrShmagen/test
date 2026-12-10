-- Execute once in u1677858_1c (MySQL 5.7).
-- Keep all existing codes, template versions, reservation states and dates.
ALTER TABLE promo_codes
    MODIFY COLUMN promo_type ENUM('gift','discount','gift_group','welcome_discount') NULL DEFAULT NULL,
    ADD COLUMN allowed_group_guids TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    ADD COLUMN excluded_group_guids TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL;

SHOW COLUMNS FROM promo_codes WHERE Field IN
    ('promo_type','allowed_group_guids','excluded_group_guids');
