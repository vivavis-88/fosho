-- MEMOLOG Rollback v3.1 (Non-Destructive)
BEGIN;

ALTER TABLE customer_orders
    DROP COLUMN IF EXISTS has_unknown_prices;

UPDATE customer_orders
SET estimated_purchase_total = 0.00
WHERE estimated_purchase_total IS NULL;

ALTER TABLE customer_orders
    ALTER COLUMN estimated_purchase_total SET DEFAULT 0.00,
    ALTER COLUMN estimated_purchase_total SET NOT NULL;

ALTER TABLE users
    DROP COLUMN IF EXISTS recovery_answer_hash,
    DROP COLUMN IF EXISTS recovery_question;

COMMIT;
