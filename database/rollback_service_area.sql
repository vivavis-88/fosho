-- MEMOLOG Rollback Script for Configurable Operating Service Area settings
-- Safely removes ONLY the service-area keys added by migration_service_area.sql.

BEGIN;

DELETE FROM settings
WHERE setting_key IN (
    'service_country_code',
    'service_country_name',
    'service_province',
    'service_city',
    'service_barangays',
    'service_center_lat',
    'service_center_lng',
    'service_radius_km',
    'service_strict_bounds'
);

COMMIT;
