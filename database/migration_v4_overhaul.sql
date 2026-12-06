-- MEMOLOG Non-Destructive Migration v4.0 (Final Master Overhaul)
-- Adds Gmail-style inbox metadata columns on order_conversations and optimizes indexes
-- for conversations, unread messages, saved addresses, and versioned receipts.
-- Safe to run multiple times (idempotent). Preserves all existing tables and data.

BEGIN;

-- 1. Inbox preview metadata on order_conversations
ALTER TABLE order_conversations
    ADD COLUMN IF NOT EXISTS last_message_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS last_message_preview VARCHAR(240) NULL;

-- Backfill last_message_at and last_message_preview from existing order_messages
UPDATE order_conversations oc
SET last_message_at = sub.created_at,
    last_message_preview = LEFT(sub.body, 240)
FROM (
    SELECT DISTINCT ON (conversation_id)
           conversation_id, created_at, body
    FROM order_messages
    ORDER BY conversation_id, message_id DESC
) sub
WHERE oc.conversation_id = sub.conversation_id
  AND (oc.last_message_at IS NULL OR oc.last_message_preview IS NULL);

-- Default last_message_at to opened_at for conversations without messages yet
UPDATE order_conversations
SET last_message_at = opened_at
WHERE last_message_at IS NULL;

-- 2. Performance indexes for inbox, unread indicators, saved addresses, and receipts
CREATE INDEX IF NOT EXISTS idx_order_conversations_customer_inbox
    ON order_conversations (customer_id, status, last_message_at DESC);

CREATE INDEX IF NOT EXISTS idx_order_conversations_rider_inbox
    ON order_conversations (rider_id, status, last_message_at DESC);

CREATE INDEX IF NOT EXISTS idx_order_messages_unread_lookup
    ON order_messages (order_id, sender_user_id)
    WHERE read_at IS NULL;

CREATE INDEX IF NOT EXISTS idx_customer_addresses_active_default
    ON customer_addresses (customer_id, is_active, is_default DESC);

CREATE INDEX IF NOT EXISTS idx_order_receipts_order_type_ver
    ON order_receipts (order_id, receipt_type, version_no DESC);

COMMIT;
