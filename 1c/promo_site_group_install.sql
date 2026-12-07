-- Run once in u1677858_1c. Existing promo codes, reservations and redemptions stay intact.
ALTER TABLE promo_codes
    MODIFY COLUMN promo_type ENUM('gift','discount','gift_group') NULL,
    ADD COLUMN site_managed TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN product_group_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
    ADD COLUMN include_subgroups TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD INDEX ix_promo_site_group (site_managed,promo_type,product_group_guid,status,user_id);
