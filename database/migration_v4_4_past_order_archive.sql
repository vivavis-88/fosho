-- MEMOLOG v4.4 Non-Destructive Migration: Customer Past Order Hide/Archive
-- Preserves all orders, receipts, deliveries, and audit records. Safe to re-run (idempotent).

BEGIN;

ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS customer_hidden_at TIMESTAMP NULL;

CREATE INDEX IF NOT EXISTS idx_customer_orders_hidden
    ON customer_orders (customer_id, customer_hidden_at);

COMMIT;
