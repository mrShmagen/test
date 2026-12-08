-- Run in u1677858_1c before uploading API v5.
CREATE TABLE IF NOT EXISTS promo_group_policies (
    product_group_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    excluded_product_guids MEDIUMTEXT CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (product_group_guid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
