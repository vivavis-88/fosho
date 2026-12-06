-- MEMOLOG Non-Destructive Migration: Configurable Operating Service Area (Philippines + City/Municipality Bounds)
-- Safe to run multiple times (idempotent). Preserves all existing tables and records.

BEGIN;

-- Insert configurable operating service-area settings (defaults to Cadiz City, Negros Occidental, Philippines)
INSERT INTO settings (setting_key, setting_value)
VALUES
    ('service_country_code', 'ph'),
    ('service_country_name', 'Philippines'),
    ('service_province', 'Negros Occidental'),
    ('service_city', 'Cadiz City'),
    ('service_barangays', ''),
    ('service_center_lat', '10.950000'),
    ('service_center_lng', '123.300000'),
    ('service_radius_km', '15'),
    ('service_strict_bounds', '1')
ON CONFLICT (setting_key) DO NOTHING;

COMMIT;
