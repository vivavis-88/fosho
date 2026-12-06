-- MEMOLOG v4.3 Non-Destructive Migration: Per-User Inbox Archive, Delete & 7-Day Auto-Cleanup
-- Preserves all orders, receipts, messages, and audit records. Safe to re-run (idempotent).

BEGIN;

ALTER TABLE order_conversations
    ADD COLUMN IF NOT EXISTS customer_archived_at TIMESTAMP NULL;

ALTER TABLE order_conversations
    ADD COLUMN IF NOT EXISTS customer_deleted_at TIMESTAMP NULL;

ALTER TABLE order_conversations
    ADD COLUMN IF NOT EXISTS rider_archived_at TIMESTAMP NULL;

ALTER TABLE order_conversations
    ADD COLUMN IF NOT EXISTS rider_deleted_at TIMESTAMP NULL;

CREATE INDEX IF NOT EXISTS idx_order_conv_inbox_cleanup
    ON order_conversations (status, closed_at, last_message_at);

COMMIT;
