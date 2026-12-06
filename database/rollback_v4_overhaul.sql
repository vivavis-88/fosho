-- Rollback for MEMOLOG Migration v4.0 (Non-destructive; preserves all orders, messages, receipts, and accounts)

BEGIN;

DROP INDEX IF EXISTS idx_order_receipts_order_type_ver;
DROP INDEX IF EXISTS idx_customer_addresses_active_default;
DROP INDEX IF EXISTS idx_order_messages_unread_lookup;
DROP INDEX IF EXISTS idx_order_conversations_rider_inbox;
DROP INDEX IF EXISTS idx_order_conversations_customer_inbox;

ALTER TABLE order_conversations
    DROP COLUMN IF EXISTS last_message_preview,
    DROP COLUMN IF EXISTS last_message_at;

COMMIT;
