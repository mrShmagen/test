-- Run in u1677858_1c. One welcome promo per user and per issued reserve card.
CREATE TABLE IF NOT EXISTS loyalty_welcome_promos (
    user_id INT NOT NULL,
    card_id INT UNSIGNED NOT NULL,
    code VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    title VARCHAR(150) NOT NULL,
    issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uniq_welcome_card (card_id),
    UNIQUE KEY uniq_welcome_code (code),
    CONSTRAINT fk_welcome_card FOREIGN KEY (card_id) REFERENCES loyalty_cards_1c(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Read-only verification of the currently published/activated template and stock.
SELECT t.template_guid,t.name,t.current_version,t.active_version,t.is_active,
       (SELECT COUNT(*) FROM promo_codes p WHERE p.template_guid=t.template_guid
          AND p.template_version=t.active_version AND p.status='active'
          AND p.user_id IS NULL AND p.reservation_id IS NULL AND p.site_managed=1
          AND p.valid_from IS NULL AND p.valid_until IS NULL) AS free_codes
FROM promo_templates t
WHERE t.name='2л по спец. цене при регистрации';
