-- Rollback for MEMOLOG Migration v4.1 (Non-destructive; preserves all notifications and order data)

BEGIN;

DROP INDEX IF EXISTS ux_order_notifications_single_acceptance;
DROP INDEX IF EXISTS idx_order_notifications_user_latest;

ALTER TABLE order_notifications
    DROP COLUMN IF EXISTS meta_json;

COMMIT;
