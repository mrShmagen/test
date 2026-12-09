-- Pivland: stage 2, reserve registry. MySQL 5.7.
-- Back up loyalty_cards_1c first. Run in the same DB as loyalty_cards_1c.
-- Does not activate or issue cards; does not change existing cards.
CREATE TABLE IF NOT EXISTS loyalty_card_reserve (
  card_id INT UNSIGNED NOT NULL,
  state ENUM('pending','ready','issued','blocked') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ready_at DATETIME DEFAULT NULL,
  issued_at DATETIME DEFAULT NULL,
  PRIMARY KEY (card_id),
  KEY idx_reserve_state (state, card_id),
  CONSTRAINT fk_reserve_card FOREIGN KEY (card_id)
    REFERENCES loyalty_cards_1c(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Register only the five cards confirmed in the test. Never enroll all ownerless cards.
-- Re-running does not reset state of already registered cards.
INSERT INTO loyalty_card_reserve (card_id)
SELECT c.id
FROM loyalty_cards_1c c
WHERE c.barcode IN (
  '7823652777714016','7823652777714017','7823652777714018',
  '7823652777714019','7823652777714020'
)
AND c.card_number = c.barcode
AND c.owner_guid IS NULL
AND c.user_id IS NULL
AND c.is_active = 0
ON DUPLICATE KEY UPDATE card_id=VALUES(card_id);

SELECT c.card_number, c.barcode, r.state, c.is_active
FROM loyalty_card_reserve r
JOIN loyalty_cards_1c c ON c.id=r.card_id
ORDER BY c.barcode;

SELECT state, COUNT(*) AS quantity
FROM loyalty_card_reserve GROUP BY state;
