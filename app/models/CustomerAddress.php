<?php

declare(strict_types=1);

/**
 * Manages saved customer addresses (customer_addresses) and order-specific delivery addresses
 * (order_delivery_addresses), keeping sensitive residential location data separable from
 * financial and audit records so configurable privacy retention and deletion work safely.
 */
class CustomerAddress extends BaseModel
{
    protected string $table = 'customer_addresses';
    protected string $primaryKey = 'address_id';

    public const PRECISION_LABELS = [
        'exact_address' => 'Exact address match',
        'street_level' => 'Street-level match (confirm house/entrance)',
        'barangay_locality' => 'Barangay / locality area (refine pin or add landmarks)',
        'general_area' => 'City / general area only (add street & landmarks)',
        'manual_pin' => 'Manually placed map pin',
        'manual_text' => 'Manually entered address',
    ];

    public const PRIVACY_STATUS_LABELS = [
        'active' => 'Active Delivery Address',
        'anonymized' => 'Anonymized (Locality Only)',
        'deleted' => 'Deleted per Privacy Policy',
    ];

    private ?int $addressId = null;
    private int $customerId = 0;
    private string $label = 'Primary';
    private string $formattedAddress = '';
    private ?string $streetAddress = null;
    private ?string $barangay = null;
    private ?string $cityMunicipality = null;
    private ?string $province = null;
    private ?string $landmarksDirections = null;
    private ?float $latitude = null;
    private ?float $longitude = null;
    private string $locationPrecision = 'manual_text';
    private bool $isDefault = false;

    public function getAddressId(): ?int { return $this->addressId; }
    public function setAddressId(?int $addressId): void { $this->addressId = $addressId; }

    public function getCustomerId(): int { return $this->customerId; }
    public function setCustomerId(int $customerId): void { $this->customerId = $customerId; }

    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): void { $this->label = trim($label) !== '' ? trim($label) : 'Primary'; }

    public function getFormattedAddress(): string { return $this->formattedAddress; }
    public function setFormattedAddress(string $formattedAddress): void { $this->formattedAddress = trim($formattedAddress); }

    public function getStreetAddress(): ?string { return $this->streetAddress; }
    public function setStreetAddress(?string $streetAddress): void { $v = trim((string) $streetAddress); $this->streetAddress = $v !== '' ? $v : null; }

    public function getBarangay(): ?string { return $this->barangay; }
    public function setBarangay(?string $barangay): void { $v = trim((string) $barangay); $this->barangay = $v !== '' ? $v : null; }

    public function getCityMunicipality(): ?string { return $this->cityMunicipality; }
    public function setCityMunicipality(?string $city): void { $v = trim((string) $city); $this->cityMunicipality = $v !== '' ? $v : null; }

    public function getProvince(): ?string { return $this->province; }
    public function setProvince(?string $province): void { $v = trim((string) $province); $this->province = $v !== '' ? $v : null; }

    public function getLandmarksDirections(): ?string { return $this->landmarksDirections; }
    public function setLandmarksDirections(?string $landmarks): void { $v = trim((string) $landmarks); $this->landmarksDirections = $v !== '' ? $v : null; }

    public function getLatitude(): ?float { return $this->latitude; }
    public function setLatitude(?float $lat): void { $this->latitude = $lat; }

    public function getLongitude(): ?float { return $this->longitude; }
    public function setLongitude(?float $lng): void { $this->longitude = $lng; }

    public function getLocationPrecision(): string { return $this->locationPrecision; }
    public function setLocationPrecision(string $precision): void
    {
        $this->locationPrecision = array_key_exists($precision, self::PRECISION_LABELS) ? $precision : 'manual_text';
    }

    public function getIsDefault(): bool { return $this->isDefault; }
    public function setIsDefault(bool $isDefault): void { $this->isDefault = $isDefault; }

    /**
     * List active saved profile addresses for a customer.
     */
    public function getForCustomer(int $customerId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT * FROM customer_addresses
                 WHERE customer_id = :cid AND is_active = TRUE
                 ORDER BY is_default DESC, updated_at DESC, address_id DESC'
            );
            $stmt->execute([':cid' => $customerId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load customer saved addresses.');
        }
    }

    /**
     * Save a new profile address for a customer without overwriting existing entries unless marked default.
     */
    public function saveProfileAddress(?int $actorUserId = null): int
    {
        if ($this->customerId <= 0 || $this->formattedAddress === '') {
            throw new RuntimeException('Customer and formatted address are required.');
        }

        try {
            $manageTx = !$this->db->inTransaction();
            if ($manageTx) {
                $this->db->beginTransaction();
            }

            if ($this->isDefault) {
                $this->db->prepare('UPDATE customer_addresses SET is_default = FALSE WHERE customer_id = :cid')
                    ->execute([':cid' => $this->customerId]);
            }

            $stmt = $this->db->prepare(
                'INSERT INTO customer_addresses
                 (customer_id, label, formatted_address, street_address, barangay, city_municipality, province,
                  landmarks_directions, latitude, longitude, location_precision, is_default, created_by)
                 VALUES
                 (:cid, :label, :fmt, :street, :brgy, :city, :prov, :land, :lat, :lng, :prec, :def, :uid)
                 RETURNING address_id'
            );
            $stmt->execute([
                ':cid' => $this->customerId,
                ':label' => $this->label,
                ':fmt' => $this->formattedAddress,
                ':street' => $this->streetAddress,
                ':brgy' => $this->barangay,
                ':city' => $this->cityMunicipality,
                ':prov' => $this->province,
                ':land' => $this->landmarksDirections,
                ':lat' => $this->latitude,
                ':lng' => $this->longitude,
                ':prec' => $this->locationPrecision,
                ':def' => $this->isDefault ? 'true' : 'false',
                ':uid' => $actorUserId,
            ]);
            $id = (int) $stmt->fetchColumn();

            if ($manageTx) {
                $this->db->commit();
            }
            return $id;
        } catch (PDOException $e) {
            if (isset($manageTx) && $manageTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to save customer address.');
        } catch (Throwable $e) {
            if (isset($manageTx) && $manageTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function removeSavedAddress(int $addressId, int $customerId): void
    {
        try {
            $stmt = $this->db->prepare(
                'UPDATE customer_addresses SET is_active = FALSE, is_default = FALSE, updated_at = NOW()
                 WHERE address_id = :aid AND customer_id = :cid'
            );
            $stmt->execute([':aid' => $addressId, ':cid' => $customerId]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to remove saved customer address.');
        }
    }

    public function setDefaultProfileAddress(int $addressId, int $customerId): void
    {
        try {
            $this->db->beginTransaction();
            $this->db->prepare('UPDATE customer_addresses SET is_default = FALSE WHERE customer_id = :cid')
                ->execute([':cid' => $customerId]);
            $this->db->prepare('UPDATE customer_addresses SET is_default = TRUE, updated_at = NOW() WHERE address_id = :aid AND customer_id = :cid AND is_active = TRUE')
                ->execute([':aid' => $addressId, ':cid' => $customerId]);
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to update default saved address.');
        }
    }

    /**
     * Save or update the order-specific delivery address (strictly separate from the customer's permanent profile).
     */
    public function upsertOrderAddress(int $orderId, array $data): void
    {
        $formatted = trim((string) ($data['formatted_address'] ?? $data['delivery_address'] ?? ''));
        $street = trim((string) ($data['street_address'] ?? '')) ?: null;
        $brgy = trim((string) ($data['barangay'] ?? '')) ?: null;
        $city = trim((string) ($data['city_municipality'] ?? '')) ?: null;
        $prov = trim((string) ($data['province'] ?? '')) ?: null;
        $landmarks = trim((string) ($data['landmarks_directions'] ?? '')) ?: null;
        $lat = (isset($data['latitude']) && $data['latitude'] !== '' && is_numeric($data['latitude'])) ? (float) $data['latitude'] : null;
        $lng = (isset($data['longitude']) && $data['longitude'] !== '' && is_numeric($data['longitude'])) ? (float) $data['longitude'] : null;

        $precision = (string) ($data['location_precision'] ?? '');
        if (!array_key_exists($precision, self::PRECISION_LABELS)) {
            $precision = ($lat !== null && $lng !== null) ? 'manual_pin' : 'manual_text';
        }

        $areaSummary = self::buildAreaSummary($city, $prov, $brgy, $formatted);
        $savedId = isset($data['saved_address_id']) && (int) $data['saved_address_id'] > 0 ? (int) $data['saved_address_id'] : null;
        $isTemporary = !empty($data['is_temporary']) || $savedId === null;
        $provider = trim((string) ($data['geocode_provider'] ?? '')) ?: ($savedId ? 'saved_profile' : 'manual');

        $stmt = $this->db->prepare(
            'INSERT INTO order_delivery_addresses
             (order_id, saved_address_id, is_temporary, formatted_address, street_address, barangay,
              city_municipality, province, area_summary, landmarks_directions, latitude, longitude,
              location_precision, geocode_provider, privacy_status, updated_at)
             VALUES
             (:oid, :sid, :tmp, :fmt, :street, :brgy, :city, :prov, :area, :land, :lat, :lng, :prec, :provdr, \'active\', NOW())
             ON CONFLICT (order_id)
             DO UPDATE SET
                 saved_address_id = EXCLUDED.saved_address_id,
                 is_temporary = EXCLUDED.is_temporary,
                 formatted_address = EXCLUDED.formatted_address,
                 street_address = EXCLUDED.street_address,
                 barangay = EXCLUDED.barangay,
                 city_municipality = EXCLUDED.city_municipality,
                 province = EXCLUDED.province,
                 area_summary = EXCLUDED.area_summary,
                 landmarks_directions = EXCLUDED.landmarks_directions,
                 latitude = EXCLUDED.latitude,
                 longitude = EXCLUDED.longitude,
                 location_precision = EXCLUDED.location_precision,
                 geocode_provider = EXCLUDED.geocode_provider,
                 privacy_status = \'active\',
                 updated_at = NOW()'
        );
        $stmt->execute([
            ':oid' => $orderId,
            ':sid' => $savedId,
            ':tmp' => $isTemporary ? 'true' : 'false',
            ':fmt' => $formatted !== '' ? $formatted : null,
            ':street' => $street,
            ':brgy' => $brgy,
            ':city' => $city,
            ':prov' => $prov,
            ':area' => $areaSummary,
            ':land' => $landmarks,
            ':lat' => $lat,
            ':lng' => $lng,
            ':prec' => $precision,
            ':provdr' => $provider,
        ]);

        // Keep lightweight display fields synced on customer_orders while active
        $this->db->prepare(
            'UPDATE customer_orders
             SET delivery_address = :addr,
                 delivery_lat = :lat,
                 delivery_lng = :lng,
                 delivery_precision = :prec,
                 delivery_area_summary = :area,
                 address_privacy_status = \'active\',
                 updated_at = NOW()
             WHERE order_id = :oid'
        )->execute([
            ':addr' => $formatted,
            ':lat' => $lat,
            ':lng' => $lng,
            ':prec' => $precision,
            ':area' => $areaSummary,
            ':oid' => $orderId,
        ]);
    }

    public function findForOrder(int $orderId): ?array
    {
        try {
            $stmt = $this->db->prepare('SELECT * FROM order_delivery_addresses WHERE order_id = :oid LIMIT 1');
            $stmt->execute([':oid' => $orderId]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load order delivery address.');
        }
    }

    /**
     * Anonymize or delete the precise residential delivery address for a completed/cancelled order.
     * Preserves all operational, earnings, and financial audit records without leaving precise street/GPS data.
     * NEVER stores the deleted address inside any log or event note.
     */
    public function redactOrderAddress(int $orderId, string $mode, int $actorUserId, string $reason = ''): bool
    {
        if (!in_array($mode, ['anonymized', 'deleted'], true)) {
            throw new RuntimeException('Invalid address privacy redaction mode.');
        }

        $manageTx = !$this->db->inTransaction();
        try {
            if ($manageTx) {
                $this->db->beginTransaction();
            }

            $ordStmt = $this->db->prepare(
                'SELECT co.order_id, co.status, co.delivery_id, co.address_privacy_status,
                        oda.area_summary, oda.city_municipality, oda.province
                 FROM customer_orders co
                 LEFT JOIN order_delivery_addresses oda ON oda.order_id = co.order_id
                 WHERE co.order_id = :oid
                 LIMIT 1'
            );
            $ordStmt->execute([':oid' => $orderId]);
            $row = $ordStmt->fetch();
            if (!$row) {
                throw new RuntimeException('Order not found.');
            }

            if (!in_array($row['status'], ['Delivered', 'Cancelled'], true)) {
                throw new RuntimeException('Precise delivery addresses are kept while an order is active. Complete or cancel the order first.');
            }

            if ($row['address_privacy_status'] === $mode) {
                if ($manageTx) {
                    $this->db->commit();
                }
                return false;
            }

            $generalArea = trim((string) ($row['area_summary'] ?? ''));
            if ($generalArea === '') {
                $parts = array_filter([(string) ($row['city_municipality'] ?? ''), (string) ($row['province'] ?? '')]);
                $generalArea = !empty($parts) ? implode(', ', $parts) : 'General service area';
            }

            $placeholder = ($mode === 'anonymized')
                ? "[Address anonymized - {$generalArea}]"
                : '[Address removed per privacy policy]';
            $cleanReason = trim($reason) !== '' ? trim($reason) : (
                $mode === 'anonymized'
                    ? 'Anonymized per address privacy policy'
                    : 'Deleted per address privacy policy'
            );

            // Scrub precise address columns from order_delivery_addresses
            if ($mode === 'deleted') {
                $this->db->prepare(
                    'UPDATE order_delivery_addresses
                     SET formatted_address = NULL,
                         street_address = NULL,
                         barangay = NULL,
                         city_municipality = NULL,
                         province = NULL,
                         area_summary = NULL,
                         landmarks_directions = NULL,
                         latitude = NULL,
                         longitude = NULL,
                         privacy_status = \'deleted\',
                         redacted_at = NOW(),
                         redacted_by = :uid,
                         redaction_reason = :reason,
                         updated_at = NOW()
                     WHERE order_id = :oid'
                )->execute([
                    ':uid' => $actorUserId,
                    ':reason' => $cleanReason,
                    ':oid' => $orderId,
                ]);

                $this->db->prepare(
                    'UPDATE customer_orders
                     SET delivery_address = :ph,
                         delivery_lat = NULL,
                         delivery_lng = NULL,
                         delivery_area_summary = NULL,
                         address_privacy_status = \'deleted\',
                         updated_at = NOW()
                     WHERE order_id = :oid'
                )->execute([
                    ':ph' => $placeholder,
                    ':oid' => $orderId,
                ]);
            } else {
                $this->db->prepare(
                    'UPDATE order_delivery_addresses
                     SET formatted_address = NULL,
                         street_address = NULL,
                         barangay = NULL,
                         area_summary = :area,
                         landmarks_directions = NULL,
                         latitude = NULL,
                         longitude = NULL,
                         privacy_status = \'anonymized\',
                         redacted_at = NOW(),
                         redacted_by = :uid,
                         redaction_reason = :reason,
                         updated_at = NOW()
                     WHERE order_id = :oid'
                )->execute([
                    ':area' => $generalArea,
                    ':uid' => $actorUserId,
                    ':reason' => $cleanReason,
                    ':oid' => $orderId,
                ]);

                $this->db->prepare(
                    'UPDATE customer_orders
                     SET delivery_address = :ph,
                         delivery_lat = NULL,
                         delivery_lng = NULL,
                         delivery_area_summary = :area,
                         address_privacy_status = \'anonymized\',
                         updated_at = NOW()
                     WHERE order_id = :oid'
                )->execute([
                    ':ph' => $placeholder,
                    ':area' => $generalArea,
                    ':oid' => $orderId,
                ]);
            }

            // Also scrub linked delivery's residential address without touching rate_applied, verification, or payouts
            if (!empty($row['delivery_id'])) {
                $this->db->prepare(
                    'UPDATE deliveries SET delivery_address = :ph WHERE delivery_id = :did'
                )->execute([
                    ':ph' => $placeholder,
                    ':did' => (int) $row['delivery_id'],
                ]);
            }

            // Log privacy action WITHOUT ever recording the old residential address
            $this->db->prepare(
                'INSERT INTO order_events (order_id, actor_user_id, event_type, order_status, summary)
                 VALUES (:oid, :uid, \'address_privacy\', :st, :summary)'
            )->execute([
                ':oid' => $orderId,
                ':uid' => $actorUserId,
                ':st' => $row['status'],
                ':summary' => ($mode === 'anonymized'
                    ? 'Precise delivery address anonymized (general area retained; financial & delivery records preserved).'
                    : 'Precise delivery address deleted per privacy policy (financial & delivery audit records preserved).'),
            ]);

            if ($manageTx) {
                $this->db->commit();
            }
            return true;
        } catch (PDOException $e) {
            if ($manageTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to redact delivery address.');
        } catch (Throwable $e) {
            if ($manageTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Apply the administrator-configured retention policy to all eligible completed/cancelled orders.
     * Never silently deletes active orders or orders when policy is 'retain'.
     */
    public function applyRetentionPolicy(int $adminUserId): int
    {
        $setting = new Setting();
        $policy = $setting->getAddressRetentionPolicy();
        $days = $setting->getAddressRetentionDays();

        if ($policy === 'retain') {
            return 0;
        }

        $targetMode = ($policy === 'auto_anonymize_after_delivery') ? 'anonymized' : 'deleted';

        try {
            if ($policy === 'retain_days') {
                $stmt = $this->db->prepare(
                    "SELECT order_id FROM customer_orders
                     WHERE status IN ('Delivered', 'Cancelled')
                       AND address_privacy_status = 'active'
                       AND COALESCE(handoff_confirmed_at, updated_at) <= NOW() - (:days || ' days')::INTERVAL"
                );
                $stmt->execute([':days' => $days]);
                $reason = "Retention window ({$days} days after completion) elapsed";
            } else {
                $stmt = $this->db->query(
                    "SELECT order_id FROM customer_orders
                     WHERE status = 'Delivered'
                       AND address_privacy_status = 'active'"
                );
                $reason = $targetMode === 'anonymized'
                    ? 'Post-delivery automatic anonymization policy'
                    : 'Post-delivery automatic deletion policy';
            }

            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $count = 0;
            foreach ($ids as $oid) {
                if ($this->redactOrderAddress((int) $oid, $targetMode, $adminUserId, $reason)) {
                    $count++;
                }
            }
            return $count;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to apply address retention policy.');
        }
    }

    public function getPrivacySummaryCounts(): array
    {
        try {
            $sql = "SELECT
                        COUNT(*) FILTER (WHERE address_privacy_status = 'active' AND status IN ('Delivered', 'Cancelled')) AS completed_retained,
                        COUNT(*) FILTER (WHERE address_privacy_status = 'anonymized') AS anonymized_count,
                        COUNT(*) FILTER (WHERE address_privacy_status = 'deleted') AS deleted_count
                    FROM customer_orders";
            return $this->db->query($sql)->fetch() ?: ['completed_retained' => 0, 'anonymized_count' => 0, 'deleted_count' => 0];
        } catch (PDOException $e) {
            return ['completed_retained' => 0, 'anonymized_count' => 0, 'deleted_count' => 0];
        }
    }

    public static function buildAreaSummary(?string $city, ?string $province, ?string $barangay, string $fallbackAddress): string
    {
        $parts = array_values(array_filter([
            trim((string) $city),
            trim((string) $province),
        ]));
        if (!empty($parts)) {
            return mb_substr(implode(', ', array_unique($parts)), 0, 150);
        }
        if (trim((string) $barangay) !== '') {
            return mb_substr(trim((string) $barangay), 0, 150);
        }
        // Derive general locality from trailing comma-separated components (never first street segment)
        $segments = array_values(array_filter(array_map('trim', explode(',', $fallbackAddress))));
        if (count($segments) >= 2) {
            return mb_substr(implode(', ', array_slice($segments, -2)), 0, 150);
        }
        return 'Local delivery area';
    }
}
