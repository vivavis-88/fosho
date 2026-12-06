-- MEMOLOG Non-Destructive Rollback Script for v3 Customer Portal, Realtime Chat & Receipts
-- Removes ONLY the tables, columns, indexes, and settings added by migration_customer_portal_v3.sql.
-- Preserves all original MEMOLOG tables, Smart Workspace tables, Service Area settings, and existing data.

BEGIN;

DROP TABLE IF EXISTS order_notifications;
DROP TABLE IF EXISTS order_support_requests;
DROP TABLE IF EXISTS order_receipts;
DROP TABLE IF EXISTS order_payments;
DROP TABLE IF EXISTS order_messages;
DROP TABLE IF EXISTS order_conversations;
DROP TABLE IF EXISTS order_assignments;

ALTER TABLE order_items
    DROP COLUMN IF EXISTS estimated_unit_price;

ALTER TABLE customer_orders
    DROP COLUMN IF EXISTS receipt_confirmed_by,
    DROP COLUMN IF EXISTS receipt_confirmed_at,
    DROP COLUMN IF EXISTS cancellation_resolved_at,
    DROP COLUMN IF EXISTS cancelled_by,
    DROP COLUMN IF EXISTS cancelled_at,
    DROP COLUMN IF EXISTS cancellation_reason,
    DROP COLUMN IF EXISTS customer_arrived_at,
    DROP COLUMN IF EXISTS receipt_display_name,
    DROP COLUMN IF EXISTS payment_status,
    DROP COLUMN IF EXISTS payment_method,
    DROP COLUMN IF EXISTS estimated_tax_amount,
    DROP COLUMN IF EXISTS estimated_additional_charges,
    DROP COLUMN IF EXISTS estimated_purchase_total,
    DROP COLUMN IF EXISTS assignment_expires_at,
    DROP COLUMN IF EXISTS assignment_status,
    DROP COLUMN IF EXISTS rider_selection_mode,
    DROP COLUMN IF EXISTS preferred_rider_id,
    DROP COLUMN IF EXISTS order_origin;

ALTER TABLE riders
    DROP CONSTRAINT IF EXISTS chk_riders_availability_status,
    DROP COLUMN IF EXISTS service_area_label,
    DROP COLUMN IF EXISTS availability_expires_at,
    DROP COLUMN IF EXISTS availability_updated_at,
    DROP COLUMN IF EXISTS availability_status;

ALTER TABLE customers
    DROP COLUMN IF EXISTS default_payment_method,
    DROP COLUMN IF EXISTS receipt_display_name,
    DROP COLUMN IF EXISTS customer_code,
    DROP COLUMN IF EXISTS user_id;

DELETE FROM settings
WHERE setting_key IN (
    'tax_enabled',
    'tax_rate_percent',
    'tax_label',
    'hub_remittance_percent',
    'rider_availability_timeout_min',
    'order_offer_timeout_min'
);

COMMIT;
