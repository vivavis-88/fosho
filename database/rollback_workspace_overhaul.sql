-- MEMOLOG Rollback Script for Rider Workspace Overhaul & Address Privacy Extension
-- Safely removes ONLY the tables, columns, and settings added by migration_workspace_overhaul.sql.
-- Preserves all 11 original MEMOLOG tables, the 8 Smart Workspace tables, and all existing data.

BEGIN;

DROP INDEX IF EXISTS idx_establishments_name_lower;
DROP INDEX IF EXISTS idx_customer_orders_privacy;
DROP INDEX IF EXISTS idx_order_delivery_addr_privacy;
DROP INDEX IF EXISTS idx_customer_addresses_customer_id;

DROP TABLE IF EXISTS order_delivery_addresses;
DROP TABLE IF EXISTS customer_addresses;

ALTER TABLE order_items
    DROP COLUMN IF EXISTS preferred_store,
    DROP COLUMN IF EXISTS preferred_brand;

ALTER TABLE customer_orders
    DROP COLUMN IF EXISTS delivery_area_summary,
    DROP COLUMN IF EXISTS address_privacy_status,
    DROP COLUMN IF EXISTS delivery_precision;

DELETE FROM settings
WHERE setting_key IN ('address_retention_policy', 'address_retention_days');

COMMIT;
