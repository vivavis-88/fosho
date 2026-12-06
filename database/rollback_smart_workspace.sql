-- MEMOLOG Rollback Script for Smart Rider Workspace Extension
-- Drops ONLY the 8 newly added Smart Workspace tables.
-- Preserves all 11 original MEMOLOG tables (roles, users, riders, customers,
-- delivery_statuses, deliveries, delivery_events, settings, rider_applications,
-- auth_codes, user_passkeys) and all existing records intact.

BEGIN;

DROP TABLE IF EXISTS order_events;
DROP TABLE IF EXISTS order_expenses;
DROP TABLE IF EXISTS order_notes;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS order_stops;
DROP TABLE IF EXISTS customer_orders;
DROP TABLE IF EXISTS establishment_products;
DROP TABLE IF EXISTS establishments;

COMMIT;
