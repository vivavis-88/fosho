-- MEMOLOG v4.4 Rollback
BEGIN;

DROP INDEX IF EXISTS idx_customer_orders_hidden;
ALTER TABLE customer_orders DROP COLUMN IF EXISTS customer_hidden_at;

COMMIT;
