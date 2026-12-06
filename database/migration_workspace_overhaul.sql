-- MEMOLOG Non-Destructive Migration: Rider Workspace Overhaul, Customer Address Separation & Privacy Controls
-- Safe to run multiple times (idempotent).
-- Preserves all 11 core MEMOLOG tables, all 8 Smart Workspace tables, all 8 delivery states, and all existing records.

BEGIN;

-- 1. Saved customer addresses (strictly separated from customers master profile and per-order destinations)
CREATE TABLE IF NOT EXISTS customer_addresses (
    address_id SERIAL PRIMARY KEY,
    customer_id INT NOT NULL REFERENCES customers(customer_id) ON DELETE CASCADE,
    label VARCHAR(60) NOT NULL DEFAULT 'Primary',
    formatted_address TEXT NOT NULL,
    street_address VARCHAR(200) NULL,
    barangay VARCHAR(120) NULL,
    city_municipality VARCHAR(120) NULL,
    province VARCHAR(120) NULL,
    landmarks_directions TEXT NULL,
    latitude DECIMAL(9,6) NULL CHECK (latitude IS NULL OR (latitude >= -90 AND latitude <= 90)),
    longitude DECIMAL(9,6) NULL CHECK (longitude IS NULL OR (longitude >= -180 AND longitude <= 180)),
    location_precision VARCHAR(30) NOT NULL DEFAULT 'manual_text' CHECK (location_precision IN (
        'exact_address',
        'street_level',
        'barangay_locality',
        'general_area',
        'manual_pin',
        'manual_text'
    )),
    is_default BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 2. Order-specific precise delivery addresses (separable from financial & audit records for privacy retention/deletion)
CREATE TABLE IF NOT EXISTS order_delivery_addresses (
    order_address_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL UNIQUE REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    saved_address_id INT NULL REFERENCES customer_addresses(address_id) ON DELETE SET NULL,
    is_temporary BOOLEAN NOT NULL DEFAULT TRUE,
    formatted_address TEXT NULL,
    street_address VARCHAR(200) NULL,
    barangay VARCHAR(120) NULL,
    city_municipality VARCHAR(120) NULL,
    province VARCHAR(120) NULL,
    area_summary VARCHAR(160) NULL,
    landmarks_directions TEXT NULL,
    latitude DECIMAL(9,6) NULL CHECK (latitude IS NULL OR (latitude >= -90 AND latitude <= 90)),
    longitude DECIMAL(9,6) NULL CHECK (longitude IS NULL OR (longitude >= -180 AND longitude <= 180)),
    location_precision VARCHAR(30) NOT NULL DEFAULT 'manual_text' CHECK (location_precision IN (
        'exact_address',
        'street_level',
        'barangay_locality',
        'general_area',
        'manual_pin',
        'manual_text'
    )),
    geocode_provider VARCHAR(40) NULL,
    privacy_status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (privacy_status IN (
        'active',
        'anonymized',
        'deleted'
    )),
    redacted_at TIMESTAMPTZ NULL,
    redacted_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    redaction_reason VARCHAR(200) NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 3. Non-destructive columns on customer_orders and order_items
ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS delivery_precision VARCHAR(30) NOT NULL DEFAULT 'manual_text',
    ADD COLUMN IF NOT EXISTS address_privacy_status VARCHAR(20) NOT NULL DEFAULT 'active',
    ADD COLUMN IF NOT EXISTS delivery_area_summary VARCHAR(160) NULL;

ALTER TABLE order_items
    ADD COLUMN IF NOT EXISTS preferred_brand VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS preferred_store VARCHAR(160) NULL;

-- 4. Backfill existing customer_orders into order_delivery_addresses safely
INSERT INTO order_delivery_addresses (
    order_id, is_temporary, formatted_address, area_summary, latitude, longitude,
    location_precision, geocode_provider, privacy_status
)
SELECT
    co.order_id,
    TRUE,
    co.delivery_address,
    COALESCE(co.delivery_area_summary, LEFT(co.delivery_address, 80)),
    co.delivery_lat,
    co.delivery_lng,
    CASE WHEN co.delivery_lat IS NOT NULL AND co.delivery_lng IS NOT NULL THEN 'manual_pin' ELSE 'manual_text' END,
    'legacy_backfill',
    'active'
FROM customer_orders co
ON CONFLICT (order_id) DO NOTHING;

-- 5. Default configurable address privacy & retention settings (non-destructive)
INSERT INTO settings (setting_key, setting_value)
VALUES
    ('address_retention_policy', 'retain'),
    ('address_retention_days', '30')
ON CONFLICT (setting_key) DO NOTHING;

-- 6. Indexes for fast search, filtering, and privacy policy enforcement
CREATE INDEX IF NOT EXISTS idx_customer_addresses_customer_id ON customer_addresses(customer_id);
CREATE INDEX IF NOT EXISTS idx_order_delivery_addr_privacy ON order_delivery_addresses(privacy_status);
CREATE INDEX IF NOT EXISTS idx_customer_orders_privacy ON customer_orders(address_privacy_status);
CREATE INDEX IF NOT EXISTS idx_establishments_name_lower ON establishments(LOWER(name));

COMMIT;
