-- MEMOLOG v4.3 Rollback
BEGIN;

DROP INDEX IF EXISTS idx_order_conv_inbox_cleanup;
ALTER TABLE order_conversations DROP COLUMN IF EXISTS customer_archived_at;
ALTER TABLE order_conversations DROP COLUMN IF EXISTS customer_deleted_at;
ALTER TABLE order_conversations DROP COLUMN IF EXISTS rider_archived_at;
ALTER TABLE order_conversations DROP COLUMN IF EXISTS rider_deleted_at;

COMMIT;
