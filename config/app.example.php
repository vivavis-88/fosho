<?php

declare(strict_types=1);

/**
 * Application Configuration for MEMOLOG.
 *
 * - APP_ENV: 'production' (default) or 'local'. The Quick Demo Login panel is only
 *   shown when APP_ENV is set to 'local'.
 * - ADMIN_2FA_EMAIL: Dedicated email address that receives 6-digit Admin 2FA codes
 *   (separate from local admin account addresses such as admin@memolog.local).
 * - MAP_TILE_URL: Tile server template for Leaflet map (defaults to OpenStreetMap).
 * - MAP_TILE_ATTRIBUTION: Attribution text displayed on the map.
 * - MAP_DEFAULT_LAT / MAP_DEFAULT_LNG: Fallback center coordinates if GPS is denied.
 * - MAP_OVERPASS_ENABLED: Enable live nearby-place lookup via OpenStreetMap Overpass API.
 *   Set to 'false' for fully offline / local-registry-only environments.
 */
return [
    'APP_ENV' => getenv('APP_ENV') ?: 'production',
    'ADMIN_2FA_EMAIL' => getenv('ADMIN_2FA_EMAIL') ?: 'hakienma@gmail.com',
    'MAP_TILE_URL' => getenv('MAP_TILE_URL') ?: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    'MAP_TILE_ATTRIBUTION' => getenv('MAP_TILE_ATTRIBUTION') ?: '&copy; OpenStreetMap contributors',
    'MAP_DEFAULT_LAT' => getenv('MAP_DEFAULT_LAT') ?: 14.5995,
    'MAP_DEFAULT_LNG' => getenv('MAP_DEFAULT_LNG') ?: 120.9842,
    'MAP_OVERPASS_ENABLED' => getenv('MAP_OVERPASS_ENABLED') ?: 'true',
];
