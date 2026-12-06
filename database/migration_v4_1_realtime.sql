-- MEMOLOG Non-Destructive Migration v4.1 (Real-Time Order Notifications & Deduplication)
-- Adds structured meta_json on order_notifications and enforces single acceptance notification per order.
-- Safe to run multiple times (idempotent). Preserves all existing data.

BEGIN;

ALTER TABLE order_notifications
    ADD COLUMN IF NOT EXISTS meta_json JSONB NULL;

CREATE INDEX IF NOT EXISTS idx_order_notifications_user_latest
    ON order_notifications (user_id, notification_id DESC);

-- Prevent duplicate order_accepted notifications for the same customer & order
CREATE UNIQUE INDEX IF NOT EXISTS ux_order_notifications_single_acceptance
    ON order_notifications (user_id, order_id, notif_type)
    WHERE notif_type = 'order_accepted' AND order_id IS NOT NULL;

COMMIT;
