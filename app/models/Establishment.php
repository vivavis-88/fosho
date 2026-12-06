<?php

declare(strict_types=1);

class Establishment extends BaseModel
{
    protected string $table = 'establishments';
    protected string $primaryKey = 'establishment_id';

    public const CATEGORIES = [
        'Bakery',
        'Restaurant',
        'Fast Food',
        'Grocery Store',
        'Convenience Store',
        'Public Market',
        'Local Stall',
        'General Merchandise',
        'Pharmacy',
        'Other',
    ];

    public const SOURCE_LABELS = [
        'merchant_catalog' => 'Merchant Catalog',
        'rider_reported' => 'Rider Reported',
        'rider_manual' => 'Manual Entry',
        'map_provider' => 'Map Directory',
        'manual_entry' => 'Manual Entry',
        'unverified' => 'Unverified',
    ];

    public const AVAILABILITY_LABELS = [
        'confirmed_available' => 'Merchant Confirmed Available',
        'reported_available' => 'Recently Reported by Rider',
        'reported_unavailable' => 'Reported Unavailable',
        'unverified' => 'Availability Unverified',
    ];

    public function search(array $filters = []): array
    {
        try {
            $conditions = ['e.is_active = TRUE'];
            $params = [];

            $q = trim((string) ($filters['q'] ?? ''));
            if ($q !== '') {
                $inferredCat = OrderNoteParser::inferCategory($q);
                $qClause = '(LOWER(e.name) LIKE LOWER(:q1)
                               OR LOWER(e.address) LIKE LOWER(:q2)
                               OR LOWER(COALESCE(e.locality, \'\')) LIKE LOWER(:q3)
                               OR LOWER(e.category) LIKE LOWER(:q4)
                               OR EXISTS (
                                   SELECT 1 FROM establishment_products ep
                                   WHERE ep.establishment_id = e.establishment_id
                                     AND (LOWER(ep.product_name) LIKE LOWER(:q5) OR LOWER(COALESCE(ep.category, \'\')) LIKE LOWER(:q6) OR LOWER(COALESCE(ep.description, \'\')) LIKE LOWER(:q7))
                               )';
                if ($inferredCat !== 'Other') {
                    $qClause .= ' OR e.category = :inferred_cat';
                    $params[':inferred_cat'] = $inferredCat;
                }
                $qClause .= ')';
                $conditions[] = $qClause;
                $like = '%' . $q . '%';
                $params[':q1'] = $like;
                $params[':q2'] = $like;
                $params[':q3'] = $like;
                $params[':q4'] = $like;
                $params[':q5'] = $like;
                $params[':q6'] = $like;
                $params[':q7'] = $like;
            }

            $category = trim((string) ($filters['category'] ?? ''));
            if ($category !== '' && in_array($category, self::CATEGORIES, true)) {
                $conditions[] = 'e.category = :category';
                $params[':category'] = $category;
            }

            $locality = trim((string) ($filters['locality'] ?? ''));
            if ($locality !== '') {
                $conditions[] = '(LOWER(COALESCE(e.locality, \'\')) LIKE LOWER(:loc1) OR LOWER(e.address) LIKE LOWER(:loc2))';
                $params[':loc1'] = '%' . $locality . '%';
                $params[':loc2'] = '%' . $locality . '%';
            }

            $where = 'WHERE ' . implode(' AND ', $conditions);

            $sql = "SELECT e.*,
                           u.full_name AS created_by_name,
                           (SELECT COUNT(*) FROM establishment_products ep WHERE ep.establishment_id = e.establishment_id) AS product_count
                    FROM establishments e
                    LEFT JOIN users u ON u.user_id = e.created_by
                    {$where}
                    ORDER BY e.updated_at DESC, e.establishment_id DESC
                    LIMIT 100";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $lat = isset($filters['lat']) && is_numeric($filters['lat']) ? (float) $filters['lat'] : null;
            $lng = isset($filters['lng']) && is_numeric($filters['lng']) ? (float) $filters['lng'] : null;
            $serviceArea = isset($filters['service_area']) && is_array($filters['service_area']) ? $filters['service_area'] : null;

            if ($lat === null && $serviceArea !== null && isset($serviceArea['center_lat'], $serviceArea['center_lng'])) {
                $lat = (float) $serviceArea['center_lat'];
                $lng = (float) $serviceArea['center_lng'];
            }

            if ($lat !== null && $lng !== null) {
                foreach ($rows as &$row) {
                    if ($row['latitude'] !== null && $row['longitude'] !== null) {
                        $row['distance_km'] = round(self::haversineKm($lat, $lng, (float) $row['latitude'], (float) $row['longitude']), 2);
                    } else {
                        $row['distance_km'] = null;
                    }
                }
                unset($row);
            }

            // Enforce active operating service-area filter so stores from distant cities are excluded when strict bounds are enabled
            if ($serviceArea !== null && !empty($serviceArea['strict_bounds'])) {
                $targetCityToken = StoreDiscoveryService::normalizeLocalityToken((string) ($serviceArea['city'] ?? ''));
                $rows = array_values(array_filter($rows, function (array $row) use ($serviceArea, $targetCityToken): bool {
                    if ($row['latitude'] !== null && $row['longitude'] !== null) {
                        return StoreDiscoveryService::isWithinServiceArea(
                            (float) $row['latitude'],
                            (float) $row['longitude'],
                            $serviceArea,
                            null,
                            ['city' => (string) ($row['locality'] ?? ''), 'display_name' => (string) ($row['address'] ?? '')]
                        );
                    }
                    // For manual local stalls without coordinates, match by city/locality name
                    if ($targetCityToken === '') {
                        return true;
                    }
                    $rowLoc = StoreDiscoveryService::normalizeLocalityToken((string) ($row['locality'] ?? '') . ' ' . (string) ($row['address'] ?? ''));
                    return $rowLoc === '' || str_contains($rowLoc, $targetCityToken);
                }));
            }

            if ($lat !== null && $lng !== null) {
                usort($rows, function (array $a, array $b): int {
                    if ($a['distance_km'] === null && $b['distance_km'] === null) {
                        return 0;
                    }
                    if ($a['distance_km'] === null) {
                        return 1;
                    }
                    if ($b['distance_km'] === null) {
                        return -1;
                    }
                    return $a['distance_km'] <=> $b['distance_km'];
                });
            }

            return $rows;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to search establishments.');
        }
    }

    public function findWithProducts(int $establishmentId, string $productQuery = ''): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT e.*, u.full_name AS created_by_name
                 FROM establishments e
                 LEFT JOIN users u ON u.user_id = e.created_by
                 WHERE e.establishment_id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $establishmentId]);
            $store = $stmt->fetch();
            if (!$store) {
                return null;
            }

            $store['products'] = $this->getProducts($establishmentId, $productQuery);
            return $store;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load establishment details.');
        }
    }

    public function getProducts(int $establishmentId, string $query = ''): array
    {
        try {
            $sql = 'SELECT ep.*, u.full_name AS created_by_name
                    FROM establishment_products ep
                    LEFT JOIN users u ON u.user_id = ep.created_by
                    WHERE ep.establishment_id = :eid';
            $params = [':eid' => $establishmentId];

            if (trim($query) !== '') {
                $sql .= ' AND (LOWER(ep.product_name) LIKE LOWER(:q1) OR LOWER(COALESCE(ep.category, \'\')) LIKE LOWER(:q2) OR LOWER(COALESCE(ep.description, \'\')) LIKE LOWER(:q3))';
                $like = '%' . trim($query) . '%';
                $params[':q1'] = $like;
                $params[':q2'] = $like;
                $params[':q3'] = $like;
            }

            $sql .= ' ORDER BY ep.product_name ASC';
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load establishment products.');
        }
    }

    public function createEstablishment(array $data, int $actorUserId): int
    {
        $category = in_array($data['category'] ?? '', self::CATEGORIES, true) ? $data['category'] : 'Other';
        $infoSource = in_array($data['info_source'] ?? '', ['merchant_catalog', 'rider_reported', 'rider_manual', 'map_provider', 'unverified'], true)
            ? $data['info_source']
            : 'rider_manual';

        $externalPlaceId = trim((string) ($data['external_place_id'] ?? ''));
        $externalPlaceId = $externalPlaceId !== '' ? $externalPlaceId : null;

        try {
            // Avoid duplicating an already-saved external map place
            if ($externalPlaceId !== null) {
                $chk = $this->db->prepare('SELECT establishment_id FROM establishments WHERE external_place_id = :ext LIMIT 1');
                $chk->execute([':ext' => $externalPlaceId]);
                $existingId = $chk->fetchColumn();
                if ($existingId !== false) {
                    return (int) $existingId;
                }
            }

            $stmt = $this->db->prepare(
                'INSERT INTO establishments (name, category, address, locality, latitude, longitude, contact_no, info_source, external_place_id, notes, created_by)
                 VALUES (:name, :category, :address, :locality, :lat, :lng, :contact_no, :info_source, :external_place_id, :notes, :created_by)
                 RETURNING establishment_id'
            );
            $stmt->execute([
                ':name' => trim((string) $data['name']),
                ':category' => $category,
                ':address' => trim((string) $data['address']),
                ':locality' => trim((string) ($data['locality'] ?? '')) ?: null,
                ':lat' => (isset($data['latitude']) && $data['latitude'] !== '' && is_numeric($data['latitude'])) ? (float) $data['latitude'] : null,
                ':lng' => (isset($data['longitude']) && $data['longitude'] !== '' && is_numeric($data['longitude'])) ? (float) $data['longitude'] : null,
                ':contact_no' => trim((string) ($data['contact_no'] ?? '')) ?: null,
                ':info_source' => $infoSource,
                ':external_place_id' => $externalPlaceId,
                ':notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                ':created_by' => $actorUserId,
            ]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to save establishment.');
        }
    }

    public function addProduct(int $establishmentId, array $data, int $actorUserId, bool $isAdmin = false): int
    {
        $source = in_array($data['info_source'] ?? '', ['merchant_catalog', 'rider_reported', 'manual_entry', 'unverified'], true)
            ? $data['info_source']
            : ($isAdmin ? 'merchant_catalog' : 'rider_reported');

        // Never mark confirmed_available unless merchant_catalog + admin
        $availability = in_array($data['availability_status'] ?? '', ['confirmed_available', 'reported_available', 'reported_unavailable', 'unverified'], true)
            ? $data['availability_status']
            : 'unverified';
        if ($availability === 'confirmed_available' && !($isAdmin && $source === 'merchant_catalog')) {
            $availability = 'reported_available';
        }

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO establishment_products
                 (establishment_id, product_name, category, description, unit_label, reference_price, info_source, availability_status, created_by)
                 VALUES (:eid, :name, :cat, :desc, :unit, :price, :source, :avail, :uid)
                 RETURNING product_id'
            );
            $stmt->execute([
                ':eid' => $establishmentId,
                ':name' => trim((string) $data['product_name']),
                ':cat' => trim((string) ($data['category'] ?? '')) ?: null,
                ':desc' => trim((string) ($data['description'] ?? '')) ?: null,
                ':unit' => trim((string) ($data['unit_label'] ?? '')) ?: null,
                ':price' => (isset($data['reference_price']) && $data['reference_price'] !== '' && is_numeric($data['reference_price']))
                    ? number_format(max(0, (float) $data['reference_price']), 2, '.', '')
                    : null,
                ':source' => $source,
                ':avail' => $availability,
                ':uid' => $actorUserId,
            ]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to add product to store catalog.');
        }
    }

    public function getAllActiveShort(): array
    {
        try {
            return $this->db->query(
                'SELECT establishment_id, name, category, address, locality, latitude, longitude, info_source
                 FROM establishments
                 WHERE is_active = TRUE
                 ORDER BY name ASC'
            )->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load establishments.');
        }
    }

    /**
     * Search matching catalog products across all active establishments (e.g. searching "pandesal" or "burger").
     * Preserves source & availability transparency without claiming unverified real-time inventory.
     */
    public function searchProductsAcrossStores(string $query, ?float $lat = null, ?float $lng = null, int $limit = 20, ?array $serviceArea = null): array
    {
        $q = trim($query);
        if ($q === '') {
            return [];
        }

        try {
            $like = '%' . $q . '%';
            $stmt = $this->db->prepare(
                'SELECT ep.*,
                        e.name AS establishment_name,
                        e.category AS establishment_category,
                        e.address AS establishment_address,
                        e.locality AS establishment_locality,
                        e.latitude AS establishment_lat,
                        e.longitude AS establishment_lng
                 FROM establishment_products ep
                 JOIN establishments e ON e.establishment_id = ep.establishment_id
                 WHERE e.is_active = TRUE
                   AND (LOWER(ep.product_name) LIKE LOWER(:q1)
                        OR LOWER(COALESCE(ep.description, \'\')) LIKE LOWER(:q2)
                        OR LOWER(COALESCE(ep.category, \'\')) LIKE LOWER(:q3))
                 ORDER BY ep.product_name ASC
                 LIMIT :lim'
            );
            $stmt->bindValue(':q1', $like);
            $stmt->bindValue(':q2', $like);
            $stmt->bindValue(':q3', $like);
            $stmt->bindValue(':lim', $limit * 3, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();

            if ($serviceArea !== null && !empty($serviceArea['strict_bounds'])) {
                $targetCityToken = StoreDiscoveryService::normalizeLocalityToken((string) ($serviceArea['city'] ?? ''));
                $rows = array_values(array_filter($rows, function (array $r) use ($serviceArea, $targetCityToken): bool {
                    if ($r['establishment_lat'] !== null && $r['establishment_lng'] !== null) {
                        return StoreDiscoveryService::isWithinServiceArea(
                            (float) $r['establishment_lat'],
                            (float) $r['establishment_lng'],
                            $serviceArea,
                            null,
                            ['city' => (string) ($r['establishment_locality'] ?? ''), 'display_name' => (string) ($r['establishment_address'] ?? '')]
                        );
                    }
                    if ($targetCityToken === '') {
                        return true;
                    }
                    $loc = StoreDiscoveryService::normalizeLocalityToken((string) ($r['establishment_locality'] ?? '') . ' ' . (string) ($r['establishment_address'] ?? ''));
                    return $loc === '' || str_contains($loc, $targetCityToken);
                }));
            }

            if ($lat !== null && $lng !== null) {
                foreach ($rows as &$r) {
                    $r['distance_km'] = ($r['establishment_lat'] !== null && $r['establishment_lng'] !== null)
                        ? round(self::haversineKm($lat, $lng, (float) $r['establishment_lat'], (float) $r['establishment_lng']), 2)
                        : null;
                }
                unset($r);
                usort($rows, function (array $a, array $b): int {
                    if ($a['distance_km'] === null && $b['distance_km'] === null) return 0;
                    if ($a['distance_km'] === null) return 1;
                    if ($b['distance_km'] === null) return -1;
                    return $a['distance_km'] <=> $b['distance_km'];
                });
            }

            return array_slice($rows, 0, $limit);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to search catalog products.');
        }
    }

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);
        return $earthRadius * (2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
