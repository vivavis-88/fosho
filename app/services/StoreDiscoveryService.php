<?php

declare(strict_types=1);

/**
 * Geographically restricted store, branch, and customer-address search service.
 * Enforces:
 *   1. Country restriction (default: Philippines, countrycodes=ph + PH coordinate envelope).
 *   2. Configured operating city / municipality bounding box (bounded=1 + radius validation).
 *   3. Server-side validation of every returned result before display.
 * Never invents coordinates, businesses, or live inventory, and never substitutes results
 * from another country (e.g. India or Spain) when no local match exists.
 */
class StoreDiscoveryService
{
    private string $cacheDir;

    // Geographic bounding envelope of the Philippines (used as a hard safety net when country_code = 'ph')
    private const PH_MIN_LAT = 4.40;
    private const PH_MAX_LAT = 21.50;
    private const PH_MIN_LNG = 116.00;
    private const PH_MAX_LNG = 127.20;

    public function __construct()
    {
        $this->cacheDir = BASE_PATH . '/storage/map_cache';
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
    }

    /**
     * Build a lat/lng bounding box around (centerLat, centerLng) for a given radius in km.
     *
     * @return array{west: float, north: float, east: float, south: float, viewbox: string}
     */
    public static function buildBoundingBox(float $centerLat, float $centerLng, float $radiusKm): array
    {
        $safeKm = max(2.0, min(60.0, $radiusKm));
        $dLat = $safeKm / 111.32;
        $cosLat = max(0.2, cos(deg2rad($centerLat)));
        $dLng = $safeKm / (111.32 * $cosLat);

        $west = round($centerLng - $dLng, 5);
        $east = round($centerLng + $dLng, 5);
        $north = round($centerLat + $dLat, 5);
        $south = round($centerLat - $dLat, 5);

        return [
            'west' => $west,
            'north' => $north,
            'east' => $east,
            'south' => $south,
            'viewbox' => sprintf('%.5f,%.5f,%.5f,%.5f', $west, $north, $east, $south),
        ];
    }

    /**
     * Validate that a coordinate + optional provider country_code belongs to the configured country.
     */
    public static function isWithinCountry(float $lat, float $lng, ?string $returnedCountryCode, string $expectedCountryCode = 'ph'): bool
    {
        $expected = strtolower(trim($expectedCountryCode)) ?: 'ph';
        if ($returnedCountryCode !== null && trim($returnedCountryCode) !== '') {
            if (strtolower(trim($returnedCountryCode)) !== $expected) {
                return false;
            }
        }
        if ($expected === 'ph') {
            if ($lat < self::PH_MIN_LAT || $lat > self::PH_MAX_LAT || $lng < self::PH_MIN_LNG || $lng > self::PH_MAX_LNG) {
                return false;
            }
        }
        return true;
    }

    /**
     * Validate that a result lies inside the configured operating service area (country + city radius).
     */
    public static function isWithinServiceArea(
        float $lat,
        float $lng,
        array $serviceArea,
        ?string $returnedCountryCode = null,
        ?array $addressParts = null
    ): bool {
        $countryCode = strtolower((string) ($serviceArea['country_code'] ?? 'ph'));
        if (!self::isWithinCountry($lat, $lng, $returnedCountryCode, $countryCode)) {
            return false;
        }

        $centerLat = (float) ($serviceArea['center_lat'] ?? 10.9500);
        $centerLng = (float) ($serviceArea['center_lng'] ?? 123.3000);
        $radiusKm = max(2.0, (float) ($serviceArea['radius_km'] ?? 15.0));
        $strict = !isset($serviceArea['strict_bounds']) || (bool) $serviceArea['strict_bounds'];

        $distKm = Establishment::haversineKm($centerLat, $centerLng, $lat, $lng);

        // Allow small buffer (+3 km) for municipal outskirts inside the configured city
        $maxAllowedKm = $strict ? ($radiusKm + 3.0) : max(35.0, $radiusKm * 2.0);
        if ($distKm > $maxAllowedKm) {
            return false;
        }

        // If provider gave city/municipality metadata and strict mode is enabled, reject clearly different distant cities
        if ($strict && $addressParts !== null && $distKm > ($radiusKm * 0.85)) {
            $targetCity = self::normalizeLocalityToken((string) ($serviceArea['city'] ?? ''));
            $retLocality = self::normalizeLocalityToken(implode(' ', array_filter([
                (string) ($addressParts['city'] ?? ''),
                (string) ($addressParts['town'] ?? ''),
                (string) ($addressParts['municipality'] ?? ''),
                (string) ($addressParts['display_name'] ?? ''),
            ])));
            if ($targetCity !== '' && $retLocality !== '' && !str_contains($retLocality, $targetCity)) {
                return false;
            }
        }

        return true;
    }

    public static function normalizeLocalityToken(string $text): string
    {
        $clean = strtolower(trim($text));
        $clean = preg_replace('/\b(city\s+of|municipality\s+of|city|brgy\.?|barangay)\b/i', '', $clean) ?? $clean;
        $clean = preg_replace('/[^a-z0-9\s]/', ' ', $clean) ?? $clean;
        return trim(preg_replace('/\s+/', ' ', $clean) ?? '');
    }

    /**
     * Resolve coordinates for a Philippine city/municipality (for Service Area configuration).
     *
     * @return array{lat: float, lng: float, display_name: string}|null
     */
    public function resolveCityCenter(string $city, string $province = '', string $countryCode = 'ph'): ?array
    {
        $q = trim(implode(', ', array_filter([$city, $province, 'Philippines'])));
        if (mb_strlen($q) < 3) {
            return null;
        }

        $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=3'
            . '&countrycodes=' . rawurlencode(strtolower($countryCode))
            . '&accept-language=en'
            . '&q=' . rawurlencode($q);

        $response = $this->httpGet($url, 6);
        if ($response === null) {
            return null;
        }
        $rows = json_decode($response, true);
        if (!is_array($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            if (!isset($row['lat'], $row['lon'])) {
                continue;
            }
            $lat = (float) $row['lat'];
            $lng = (float) $row['lon'];
            $cc = $row['address']['country_code'] ?? null;
            if (!self::isWithinCountry($lat, $lng, is_string($cc) ? $cc : null, $countryCode)) {
                continue;
            }
            return [
                'lat' => round($lat, 6),
                'lng' => round($lng, 6),
                'display_name' => (string) ($row['display_name'] ?? $q),
            ];
        }
        return null;
    }

    /**
     * Search establishments and branches strictly within the configured country & operating service area.
     *
     * @return array{ok: bool, places: array<int, array<string, mixed>>, outside_area_excluded: int, notice: string, area_label: string}
     */
    public function searchEstablishments(
        string $query,
        float $lat,
        float $lng,
        string $category = '',
        ?array $serviceArea = null
    ): array {
        $area = $serviceArea ?? Setting::getActiveServiceArea();
        $areaLabel = trim(($area['city'] ?? '') . ', ' . ($area['province'] ?? ''), ', ');
        $radiusKm = max(2.0, min(60.0, (float) ($area['radius_km'] ?? 15.0)));
        $radiusMeters = (int) min(25000, round($radiusKm * 1000));

        // Guard against stale/out-of-country coordinates passed from a browser
        if (!self::isWithinCountry($lat, $lng, null, (string) ($area['country_code'] ?? 'ph'))) {
            $lat = (float) ($area['center_lat'] ?? 10.9500);
            $lng = (float) ($area['center_lng'] ?? 123.3000);
        }

        if (!Config::overpassEnabled()) {
            return [
                'ok' => false,
                'places' => [],
                'outside_area_excluded' => 0,
                'area_label' => $areaLabel,
                'notice' => "External map search is disabled. Showing MEMOLOG local directory for {$areaLabel}.",
            ];
        }

        $cleanQ = trim($query);
        $combined = [];
        $seen = [];
        $excludedOutside = 0;

        // 1. Bounded Nominatim search strictly restricted to countrycodes=ph + service-area viewbox
        $inferredCat = ($category !== '') ? $category : ($cleanQ !== '' ? OrderNoteParser::inferCategory($cleanQ) : '');
        $usedCategoryFallback = false;
        if ($cleanQ !== '') {
            $nomRes = $this->searchNominatimPlacesBounded($cleanQ, $lat, $lng, $category, $area);
            $excludedOutside += $nomRes['excluded'];
            foreach ($nomRes['places'] as $p) {
                $seen[$p['external_place_id']] = true;
                $combined[] = $p;
            }

            // Product-to-category discovery ONLY for generic product queries (e.g. "pandesal", "bread", "eggs", "medicine"),
            // NEVER when searching a specific brand name (e.g. "McDonald's", "Jollibee") or a foreign location!
            $genericProductTerms = [
                'pandesal', 'pan de sal', 'bread', 'loaf', 'ensaymada', 'monay', 'cake', 'pastry',
                'bottled water', 'water', 'mineral water', 'ice', 'chips', 'soda', 'softdrink',
                'eggs', 'egg', 'itlog', 'milk', 'gatas', 'rice', 'bigas', 'cooking oil', 'sugar', 'coffee', 'noodles',
                'fish', 'isda', 'pork', 'baboy', 'chicken', 'manok', 'vegetable', 'gulay', 'fruit', 'prutas', 'meat',
                'medicine', 'gamot', 'paracetamol', 'vitamin', 'alcohol', 'bandage',
            ];
            $isGenericProduct = false;
            $qLower = strtolower($cleanQ);
            foreach ($genericProductTerms as $gp) {
                if ($qLower === $gp || preg_match('/\b' . preg_quote($gp, '/') . '\b/i', $qLower)) {
                    $isGenericProduct = true;
                    break;
                }
            }
            if (empty($combined) && $isGenericProduct && $inferredCat !== '' && $inferredCat !== 'Other') {
                $catTerm = match ($inferredCat) {
                    'Grocery Store' => 'grocery',
                    'Convenience Store' => 'convenience',
                    'Public Market' => 'public market',
                    default => strtolower($inferredCat),
                };
                $catRes = $this->searchNominatimPlacesBounded($catTerm, $lat, $lng, $inferredCat, $area);
                $excludedOutside += $catRes['excluded'];
                foreach ($catRes['places'] as $p) {
                    if (!isset($seen[$p['external_place_id']])) {
                        $seen[$p['external_place_id']] = true;
                        $combined[] = $p;
                        $usedCategoryFallback = true;
                    }
                }
            }
        }

        // 2. Overpass local radius query (especially useful for mapped bakeries, markets, fast food, pharmacies in PH towns)
        $overpassName = ($cleanQ !== '' && strcasecmp($cleanQ, $inferredCat) !== 0 && !in_array(strtolower($cleanQ), ['bakery', 'pandesal', 'grocery', 'grocery store', 'public market', 'convenience store', 'pharmacy', 'sari-sari', 'sari-sari store', 'restaurant', 'fast food'], true))
            ? $cleanQ
            : '';

        if ($cleanQ === '' || count($combined) < 6) {
            $ov = $this->fetchNearbyFromOverpass($lat, $lng, $radiusMeters, $inferredCat, $overpassName, $area);
            $excludedOutside += $ov['excluded'];
            foreach ($ov['places'] as $p) {
                if (!isset($seen[$p['external_place_id']])) {
                    $seen[$p['external_place_id']] = true;
                    $combined[] = $p;
                }
            }
        }

        usort($combined, fn(array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);
        $combined = array_slice($combined, 0, 20);

        if (empty($combined)) {
            $notice = "No mapped establishments matched" . ($cleanQ !== '' ? " \"{$cleanQ}\"" : '') . " inside {$areaLabel}. "
                . "Try a broader term (e.g. bakery, market, grocery), change your selected operating area, or add the establishment manually.";
        } elseif ($usedCategoryFallback) {
            $notice = "Showing " . count($combined) . " nearby {$inferredCat} location(s) in {$areaLabel} relevant to \"{$cleanQ}\". Product stock is unverified unless confirmed.";
        } else {
            $notice = "Showing " . count($combined) . " mapped location(s) within {$areaLabel} (Philippines). Map directory shows location only — product stock is unverified unless confirmed.";
        }

        return [
            'ok' => true,
            'places' => $combined,
            'outside_area_excluded' => $excludedOutside,
            'area_label' => $areaLabel,
            'notice' => $notice,
        ];
    }

    /**
     * Nominatim place-name search with HARD countrycodes=ph + bounded=1 + viewbox + server-side validation.
     *
     * @return array{places: array<int, array<string, mixed>>, excluded: int}
     */
    private function searchNominatimPlacesBounded(
        string $query,
        float $searchLat,
        float $searchLng,
        string $category,
        array $area
    ): array {
        $countryCode = strtolower((string) ($area['country_code'] ?? 'ph'));
        $city = (string) ($area['city'] ?? 'Cadiz City');
        $province = (string) ($area['province'] ?? 'Negros Occidental');
        $radiusKm = (float) ($area['radius_km'] ?? 15.0);
        $bbox = self::buildBoundingBox((float) $area['center_lat'], (float) $area['center_lng'], $radiusKm);

        $cacheKey = 'nom_ph_place_v2_' . md5(strtolower($query) . '_' . $countryCode . '_' . $bbox['viewbox'] . '_' . $category);
        $cached = $this->readCache($cacheKey, 900);
        if ($cached !== null) {
            return $cached;
        }

        // Query Nominatim with HARD countrycodes + bounded=1 inside the service area viewbox
        $queriesToTry = [$query];
        if (stripos($query, self::normalizeLocalityToken($city)) === false) {
            $queriesToTry[] = trim($query . ', ' . $city);
        }

        $places = [];
        $seen = [];
        $excluded = 0;

        foreach ($queriesToTry as $qText) {
            $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=12'
                . '&countrycodes=' . rawurlencode($countryCode)
                . '&viewbox=' . rawurlencode($bbox['viewbox'])
                . '&bounded=1'
                . '&accept-language=en'
                . '&q=' . rawurlencode($qText);

            $response = $this->httpGet($url, 6);
            if ($response === null) {
                continue;
            }
            $rows = json_decode($response, true);
            if (!is_array($rows)) {
                continue;
            }

            foreach ($rows as $row) {
                if (!isset($row['lat'], $row['lon'])) {
                    continue;
                }
                $pLat = (float) $row['lat'];
                $pLng = (float) $row['lon'];
                $addr = is_array($row['address'] ?? null) ? $row['address'] : [];
                $cc = isset($addr['country_code']) ? (string) $addr['country_code'] : null;

                // Skip plain road/boundary results in establishment search (only return real places/POIs)
                $rowClass = strtolower((string) ($row['class'] ?? ''));
                if (in_array($rowClass, ['highway', 'boundary', 'waterway', 'natural'], true)) {
                    continue;
                }

                // Hard server-side country & operating service-area validation
                if (!self::isWithinServiceArea($pLat, $pLng, $area, $cc, array_merge($addr, ['display_name' => $row['display_name'] ?? '']))) {
                    $excluded++;
                    continue;
                }

                $extId = 'osm:' . ($row['osm_type'] ?? 'node') . ':' . ($row['osm_id'] ?? md5((string) ($row['display_name'] ?? '')));
                if (isset($seen[$extId])) {
                    continue;
                }
                $seen[$extId] = true;

                $rawName = trim((string) ($row['name'] ?? ''));
                if ($rawName === '') {
                    $parts = explode(',', (string) ($row['display_name'] ?? $query));
                    $rawName = trim($parts[0]);
                }
                if ($rawName === '') {
                    continue;
                }

                $locality = (string) ($addr['city'] ?? $addr['town'] ?? $addr['municipality'] ?? $city);
                $mappedCat = $this->mapNominatimRowToCategory($row, $rawName, $category);
                $distKm = round(Establishment::haversineKm($searchLat, $searchLng, $pLat, $pLng), 2);

                $places[] = [
                    'establishment_id' => null,
                    'external_place_id' => $extId,
                    'name' => $rawName,
                    'category' => $mappedCat,
                    'address' => (string) ($row['display_name'] ?? $rawName),
                    'locality' => $locality,
                    'province' => (string) ($addr['province'] ?? $addr['state'] ?? $province),
                    'country_code' => strtoupper($cc ?? $countryCode),
                    'latitude' => round($pLat, 6),
                    'longitude' => round($pLng, 6),
                    'contact_no' => '',
                    'info_source' => 'map_provider',
                    'product_count' => 0,
                    'distance_km' => $distKm,
                ];
            }

            if (!empty($places)) {
                break;
            }
        }

        usort($places, fn(array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);
        $out = ['places' => array_slice($places, 0, 12), 'excluded' => $excluded];
        $this->writeCache($cacheKey, $out);
        return $out;
    }

    /**
     * Overpass radius search strictly anchored to the configured service area.
     *
     * @return array{places: array<int, array<string, mixed>>, excluded: int}
     */
    private function fetchNearbyFromOverpass(
        float $lat,
        float $lng,
        int $radiusMeters,
        string $category,
        string $nameFilter,
        array $area
    ): array {
        $radiusMeters = max(500, min(20000, $radiusMeters));
        $cacheKey = sprintf('ov_ph_v2_%s_%s_%d_%s_%s', round($lat, 3), round($lng, 3), $radiusMeters, preg_replace('/[^a-z]/i', '', $category), md5(strtolower($nameFilter)));
        $cached = $this->readCache($cacheKey, 600);
        if ($cached !== null) {
            return $cached;
        }

        $safeName = trim((string) preg_replace('/[^a-zA-Z0-9\s\-\'\.]/', '', $nameFilter));
        if ($safeName !== '') {
            $query = "[out:json][timeout:8];(\n"
                . "  node[\"name\"~\"{$safeName}\",i](around:{$radiusMeters},{$lat},{$lng});\n"
                . "  way[\"name\"~\"{$safeName}\",i](around:{$radiusMeters},{$lat},{$lng});\n"
                . ");out center 25;";
        } else {
            $tagFilter = $this->overpassFilterForCategory($category);
            if ($category === '' || $category === 'Other') {
                $query = "[out:json][timeout:8];(\n"
                    . "  node[\"shop\"~\"bakery|convenience|supermarket|greengrocer|general|variety_store|kiosk\"](around:{$radiusMeters},{$lat},{$lng});\n"
                    . "  node[\"amenity\"~\"fast_food|restaurant|cafe|marketplace|pharmacy\"](around:{$radiusMeters},{$lat},{$lng});\n"
                    . "  way[\"shop\"~\"bakery|convenience|supermarket\"](around:{$radiusMeters},{$lat},{$lng});\n"
                    . "  way[\"amenity\"~\"fast_food|restaurant|marketplace|pharmacy\"](around:{$radiusMeters},{$lat},{$lng});\n"
                    . ");out center 35;";
            } else {
                $query = "[out:json][timeout:8];(\n"
                    . "  node{$tagFilter}(around:{$radiusMeters},{$lat},{$lng});\n"
                    . "  way{$tagFilter}(around:{$radiusMeters},{$lat},{$lng});\n"
                    . ");out center 35;";
            }
        }

        $response = $this->httpPost(
            'https://overpass-api.de/api/interpreter',
            'data=' . rawurlencode($query),
            'application/x-www-form-urlencoded',
            7
        );

        if ($response === null) {
            return ['places' => [], 'excluded' => 0];
        }

        $json = json_decode($response, true);
        if (!is_array($json) || !isset($json['elements'])) {
            return ['places' => [], 'excluded' => 0];
        }

        $places = [];
        $excluded = 0;
        $defaultCity = (string) ($area['city'] ?? '');
        $defaultProv = (string) ($area['province'] ?? '');

        foreach ($json['elements'] as $el) {
            $tags = $el['tags'] ?? [];
            $name = trim((string) ($tags['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $pLat = isset($el['lat']) ? (float) $el['lat'] : (isset($el['center']['lat']) ? (float) $el['center']['lat'] : null);
            $pLng = isset($el['lon']) ? (float) $el['lon'] : (isset($el['center']['lon']) ? (float) $el['center']['lon'] : null);
            if ($pLat === null || $pLng === null) {
                continue;
            }

            if (!self::isWithinServiceArea($pLat, $pLng, $area, null, null)) {
                $excluded++;
                continue;
            }

            $mappedCategory = $this->mapOsmTagsToCategory($tags);
            if ($category !== '' && $category !== 'Other' && $mappedCategory !== $category && $safeName === '') {
                continue;
            }

            $addrParts = array_filter([
                $tags['addr:housenumber'] ?? '',
                $tags['addr:street'] ?? '',
                $tags['addr:suburb'] ?? ($tags['addr:barangay'] ?? ''),
                $tags['addr:city'] ?? ($tags['addr:town'] ?? $defaultCity),
                $defaultProv,
            ]);
            $address = !empty($addrParts)
                ? implode(', ', array_unique($addrParts))
                : trim("{$defaultCity}, {$defaultProv}", ', ');

            $places[] = [
                'establishment_id' => null,
                'external_place_id' => 'osm:' . ($el['type'] ?? 'node') . ':' . ($el['id'] ?? ''),
                'name' => $name,
                'category' => $mappedCategory,
                'address' => $address,
                'locality' => (string) ($tags['addr:city'] ?? $tags['addr:town'] ?? $defaultCity),
                'province' => $defaultProv,
                'country_code' => strtoupper((string) ($area['country_code'] ?? 'PH')),
                'latitude' => round($pLat, 6),
                'longitude' => round($pLng, 6),
                'contact_no' => (string) ($tags['phone'] ?? $tags['contact:phone'] ?? ''),
                'info_source' => 'map_provider',
                'product_count' => 0,
                'distance_km' => round(Establishment::haversineKm($lat, $lng, $pLat, $pLng), 2),
            ];
        }

        usort($places, fn(array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);
        $out = ['places' => array_slice($places, 0, 25), 'excluded' => $excluded];
        $this->writeCache($cacheKey, $out);
        return $out;
    }

    /**
     * Customer address autocomplete / geocoding strictly restricted to the Philippines
     * and validated against the configured operating service area.
     * Never returns results from India or other countries.
     *
     * @return array{ok: bool, results: array<int, array<string, mixed>>, outside_area_excluded: int, area_label: string, notice: string}
     */
    public function geocodeAddress(string $query, ?array $serviceArea = null): array
    {
        $area = $serviceArea ?? Setting::getActiveServiceArea();
        $countryCode = strtolower((string) ($area['country_code'] ?? 'ph'));
        $city = (string) ($area['city'] ?? 'Cadiz City');
        $province = (string) ($area['province'] ?? 'Negros Occidental');
        $radiusKm = (float) ($area['radius_km'] ?? 15.0);
        $areaLabel = trim("{$city}, {$province}", ', ');

        $q = trim($query);
        if (mb_strlen($q) < 2) {
            return [
                'ok' => false,
                'results' => [],
                'outside_area_excluded' => 0,
                'area_label' => $areaLabel,
                'notice' => "Type at least 2 characters to search addresses in {$areaLabel}.",
            ];
        }

        $bbox = self::buildBoundingBox((float) $area['center_lat'], (float) $area['center_lng'], $radiusKm);
        $cacheKey = 'nom_addr_ph_v3_' . md5(strtolower($q) . '_' . $countryCode . '_' . $bbox['viewbox'] . '_' . ($area['barangays'] ?? ''));
        $cached = $this->readCache($cacheKey, 3600);
        if ($cached !== null) {
            return $cached;
        }

        // First search bounded inside the configured city/municipality box (with countrycodes=ph & bounded=1)
        $queries = [$q];
        if (stripos($q, self::normalizeLocalityToken($city)) === false) {
            $queries[] = trim("{$q}, {$city}");
            $queries[] = trim("{$q}, {$city}, {$province}");
        }

        $results = [];
        $seenCoords = [];
        $excludedOutside = 0;
        $providerReached = false;

        // 0. Include matching Admin-configured Barangay coverage entries as instant local Philippine suggestions
        $rawBarangays = trim((string) ($area['barangays'] ?? ''));
        if ($rawBarangays !== '') {
            $brgyList = array_values(array_filter(array_map('trim', explode(',', $rawBarangays))));
            foreach ($brgyList as $brgyName) {
                if (stripos($brgyName, $q) !== false || stripos('Barangay ' . $brgyName, $q) !== false) {
                    $formattedBrgy = "Brgy. {$brgyName}, {$city}, {$province}, Philippines";
                    $results[] = [
                        'display_name' => $formattedBrgy,
                        'formatted_address' => $formattedBrgy,
                        'lat' => round((float) $area['center_lat'], 6),
                        'lng' => round((float) $area['center_lng'], 6),
                        'latitude' => round((float) $area['center_lat'], 6),
                        'longitude' => round((float) $area['center_lng'], 6),
                        'street_address' => '',
                        'barangay' => $brgyName,
                        'city_municipality' => $city,
                        'province' => $province,
                        'country_code' => strtoupper($countryCode),
                        'area_summary' => CustomerAddress::buildAreaSummary($city, $province, $brgyName, $formattedBrgy),
                        'location_precision' => 'barangay_locality',
                        'precision_label' => CustomerAddress::PRECISION_LABELS['barangay_locality'] ?? 'Barangay / locality area',
                        'geocode_provider' => 'service_area_barangay',
                    ];
                }
            }
        }

        foreach ($queries as $qTry) {
            $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=8'
                . '&countrycodes=' . rawurlencode($countryCode)
                . '&viewbox=' . rawurlencode($bbox['viewbox'])
                . '&bounded=1'
                . '&accept-language=en'
                . '&q=' . rawurlencode($qTry);

            $response = $this->httpGet($url, 6);
            if ($response === null) {
                continue;
            }
            $providerReached = true;
            $rows = json_decode($response, true);
            if (!is_array($rows)) {
                continue;
            }

            foreach ($rows as $row) {
                if (!isset($row['lat'], $row['lon'])) {
                    continue;
                }
                $rLat = (float) $row['lat'];
                $rLng = (float) $row['lon'];
                $addr = is_array($row['address'] ?? null) ? $row['address'] : [];
                $cc = isset($addr['country_code']) ? (string) $addr['country_code'] : null;

                // Hard server-side country + service-area validation
                if (!self::isWithinServiceArea($rLat, $rLng, $area, $cc, array_merge($addr, ['display_name' => $row['display_name'] ?? '']))) {
                    $excludedOutside++;
                    continue;
                }

                $coordKey = round($rLat, 5) . ',' . round($rLng, 5);
                if (isset($seenCoords[$coordKey])) {
                    continue;
                }
                $seenCoords[$coordKey] = true;

                $house = trim((string) ($addr['house_number'] ?? ''));
                $road = trim((string) ($addr['road'] ?? $addr['pedestrian'] ?? $addr['residential'] ?? ''));
                $street = trim($house . ' ' . $road);
                $barangay = trim((string) ($addr['quarter'] ?? $addr['neighbourhood'] ?? $addr['suburb'] ?? $addr['village'] ?? ''));
                $rCity = trim((string) ($addr['city'] ?? $addr['town'] ?? $addr['municipality'] ?? $city));
                $rProvince = trim((string) ($addr['province'] ?? $addr['state'] ?? $province));
                $precision = $this->classifyPrecision($row, $addr, $house, $road, $barangay);

                $displayName = (string) ($row['display_name'] ?? $q);
                $results[] = [
                    'display_name' => $displayName,
                    'formatted_address' => $displayName,
                    'lat' => round($rLat, 6),
                    'lng' => round($rLng, 6),
                    'latitude' => round($rLat, 6),
                    'longitude' => round($rLng, 6),
                    'street_address' => $street,
                    'barangay' => $barangay,
                    'city_municipality' => $rCity,
                    'province' => $rProvince,
                    'country_code' => strtoupper($cc ?? $countryCode),
                    'area_summary' => CustomerAddress::buildAreaSummary($rCity, $rProvince, $barangay, $displayName),
                    'location_precision' => $precision,
                    'precision_label' => CustomerAddress::PRECISION_LABELS[$precision] ?? 'Approximate location',
                    'geocode_provider' => 'nominatim_ph_bounded',
                ];
            }

            if (count($results) >= 5) {
                break;
            }
        }

        if (count($results) < 4) {
            try {
                $localEsts = (new Establishment())->search([
                    'q' => $q,
                    'service_area' => $area,
                ]);
                foreach (array_slice($localEsts, 0, 4) as $le) {
                    $eLat = isset($le['latitude']) && is_numeric($le['latitude']) ? (float) $le['latitude'] : null;
                    $eLng = isset($le['longitude']) && is_numeric($le['longitude']) ? (float) $le['longitude'] : null;
                    if ($eLat !== null && $eLng !== null && !self::isWithinServiceArea($eLat, $eLng, $area, $countryCode, null)) {
                        continue;
                    }
                    $label = trim($le['name'] . ', ' . $le['address'], ', ');
                    $coordKey = ($eLat !== null && $eLng !== null) ? (round($eLat, 5) . ',' . round($eLng, 5)) : ('local_' . $le['establishment_id']);
                    if (isset($seenCoords[$coordKey])) {
                        continue;
                    }
                    $seenCoords[$coordKey] = true;
                    $results[] = [
                        'display_name' => $label,
                        'formatted_address' => $label,
                        'lat' => $eLat !== null ? round($eLat, 6) : null,
                        'lng' => $eLng !== null ? round($eLng, 6) : null,
                        'latitude' => $eLat !== null ? round($eLat, 6) : null,
                        'longitude' => $eLng !== null ? round($eLng, 6) : null,
                        'street_address' => (string) ($le['address'] ?? ''),
                        'barangay' => '',
                        'city_municipality' => (string) ($le['locality'] ?: $city),
                        'province' => $province,
                        'country_code' => strtoupper($countryCode),
                        'area_summary' => CustomerAddress::buildAreaSummary((string) ($le['locality'] ?: $city), $province, '', $label),
                        'location_precision' => ($eLat !== null && $eLng !== null) ? 'street_level' : 'barangay_locality',
                        'precision_label' => 'Local landmark in ' . $city,
                        'geocode_provider' => 'memolog_local_directory',
                    ];
                }
            } catch (Throwable) {
                // Non-fatal fallback
            }
        }

        if (!$providerReached && empty($results)) {
            return [
                'ok' => false,
                'results' => [],
                'outside_area_excluded' => 0,
                'area_label' => $areaLabel,
                'notice' => "Address search provider is temporarily unavailable. Type the full address manually in {$areaLabel} and optionally place the customer pin on the map.",
            ];
        }

        $notice = empty($results)
            ? "No address match found inside {$areaLabel} (Philippines). Try a street, barangay, or landmark name, change the active operating city, or type the address manually."
            : "Showing Philippine address suggestions within {$areaLabel}.";

        $out = [
            'ok' => !empty($results),
            'results' => array_slice($results, 0, 6),
            'outside_area_excluded' => $excludedOutside,
            'area_label' => $areaLabel,
            'notice' => $notice,
        ];
        $this->writeCache($cacheKey, $out);
        return $out;
    }

    private function classifyPrecision(array $row, array $addr, string $house, string $road, string $barangay): string
    {
        $addresstype = strtolower((string) ($row['addresstype'] ?? $row['type'] ?? ''));
        $class = strtolower((string) ($row['class'] ?? ''));

        if ($house !== '' || in_array($addresstype, ['house', 'building', 'residential', 'apartments', 'amenity', 'shop', 'office'], true) || in_array($class, ['building', 'amenity', 'shop'], true)) {
            return $house !== '' ? 'exact_address' : 'street_level';
        }
        if ($road !== '' || in_array($addresstype, ['road', 'street', 'pedestrian', 'footway'], true) || $class === 'highway') {
            return 'street_level';
        }
        if ($barangay !== '' || in_array($addresstype, ['suburb', 'quarter', 'neighbourhood', 'village', 'hamlet'], true)) {
            return 'barangay_locality';
        }
        return 'general_area';
    }

    private function mapNominatimRowToCategory(array $row, string $name, string $requestedCategory): string
    {
        $type = strtolower((string) ($row['type'] ?? ''));
        $class = strtolower((string) ($row['class'] ?? ''));
        $mapped = $this->mapOsmTagsToCategory([
            'shop' => $class === 'shop' ? $type : '',
            'amenity' => $class === 'amenity' ? $type : '',
        ]);
        if ($mapped !== 'Other') {
            return $mapped;
        }
        $inferred = OrderNoteParser::inferCategory($name . ' ' . $type);
        if ($inferred !== 'Other') {
            return $inferred;
        }
        return $requestedCategory !== '' ? $requestedCategory : 'Other';
    }

    private function overpassFilterForCategory(string $category): string
    {
        return match ($category) {
            'Bakery' => '["shop"="bakery"]',
            'Restaurant' => '["amenity"~"restaurant|cafe"]',
            'Fast Food' => '["amenity"="fast_food"]',
            'Grocery Store' => '["shop"~"supermarket|greengrocer|general"]',
            'Convenience Store' => '["shop"="convenience"]',
            'Public Market' => '["amenity"="marketplace"]',
            'Local Stall' => '["shop"~"kiosk|variety_store|farm"]',
            'General Merchandise' => '["shop"~"department_store|hardware|stationery|variety_store"]',
            'Pharmacy' => '["amenity"="pharmacy"]',
            default => '["shop"~"bakery|convenience|supermarket|greengrocer|general|variety_store|kiosk|hardware|department_store"]',
        };
    }

    private function mapOsmTagsToCategory(array $tags): string
    {
        $shop = strtolower((string) ($tags['shop'] ?? ''));
        $amenity = strtolower((string) ($tags['amenity'] ?? ''));

        if ($shop === 'bakery') {
            return 'Bakery';
        }
        if ($amenity === 'fast_food') {
            return 'Fast Food';
        }
        if (in_array($amenity, ['restaurant', 'cafe'], true)) {
            return 'Restaurant';
        }
        if ($amenity === 'marketplace') {
            return 'Public Market';
        }
        if ($amenity === 'pharmacy') {
            return 'Pharmacy';
        }
        if ($shop === 'convenience') {
            return 'Convenience Store';
        }
        if (in_array($shop, ['supermarket', 'greengrocer', 'general'], true)) {
            return 'Grocery Store';
        }
        if (in_array($shop, ['kiosk', 'farm'], true)) {
            return 'Local Stall';
        }
        if (in_array($shop, ['department_store', 'hardware', 'stationery', 'variety_store'], true)) {
            return 'General Merchandise';
        }
        return 'Other';
    }

    private function httpGet(string $url, int $timeoutSec = 6): ?string
    {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "User-Agent: MEMOLOG-RiderWorkspace/2.1\r\nAccept: application/json\r\n",
                'timeout' => $timeoutSec,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $data = @file_get_contents($url, false, $ctx);
        return ($data !== false && $data !== '') ? $data : null;
    }

    private function httpPost(string $url, string $body, string $contentType, int $timeoutSec = 7): ?string
    {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "User-Agent: MEMOLOG-RiderWorkspace/2.1\r\nContent-Type: {$contentType}\r\nAccept: application/json\r\n",
                'content' => $body,
                'timeout' => $timeoutSec,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $data = @file_get_contents($url, false, $ctx);
        return ($data !== false && $data !== '') ? $data : null;
    }

    private function readCache(string $key, int $ttlSeconds): ?array
    {
        $file = $this->cacheDir . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $key) . '.json';
        if (!file_exists($file)) {
            return null;
        }
        if ((time() - (int) @filemtime($file)) > $ttlSeconds) {
            return null;
        }
        $decoded = json_decode((string) @file_get_contents($file), true);
        return is_array($decoded) ? $decoded : null;
    }

    private function writeCache(string $key, array $data): void
    {
        $file = $this->cacheDir . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $key) . '.json';
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE));
    }
}
