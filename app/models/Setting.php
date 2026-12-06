<?php

declare(strict_types=1);

class Setting extends BaseModel
{
    protected string $table = 'settings';
    protected string $primaryKey = 'setting_key';

    public const ADDRESS_RETENTION_POLICIES = [
        'retain' => 'Retain precise addresses after completion (Manual redaction only)',
        'auto_anonymize_after_delivery' => 'Auto-anonymize after delivery (keep general city/area only)',
        'auto_delete_after_delivery' => 'Auto-delete precise address immediately after delivery',
        'retain_days' => 'Retain for configured days after completion, then eligible for purge',
    ];

    /**
     * Built-in Philippine city/municipality reference centers for reliable service-area setup even offline.
     */
    public const PH_CITY_PRESETS = [
        'Cadiz City' => ['province' => 'Negros Occidental', 'lat' => 10.9500, 'lng' => 123.3000],
        'Sagay City' => ['province' => 'Negros Occidental', 'lat' => 10.8967, 'lng' => 123.4158],
        'Escalante City' => ['province' => 'Negros Occidental', 'lat' => 10.8403, 'lng' => 123.4992],
        'Victorias City' => ['province' => 'Negros Occidental', 'lat' => 10.9000, 'lng' => 123.0714],
        'Silay City' => ['province' => 'Negros Occidental', 'lat' => 10.7995, 'lng' => 122.9763],
        'Talisay City' => ['province' => 'Negros Occidental', 'lat' => 10.7376, 'lng' => 122.9665],
        'Bacolod City' => ['province' => 'Negros Occidental', 'lat' => 10.6765, 'lng' => 122.9509],
        'Bago City' => ['province' => 'Negros Occidental', 'lat' => 10.5388, 'lng' => 122.8384],
        'Kabankalan City' => ['province' => 'Negros Occidental', 'lat' => 9.9896, 'lng' => 122.8122],
        'San Carlos City' => ['province' => 'Negros Occidental', 'lat' => 10.4892, 'lng' => 123.4192],
        'Iloilo City' => ['province' => 'Iloilo', 'lat' => 10.7202, 'lng' => 122.5621],
        'Cebu City' => ['province' => 'Cebu', 'lat' => 10.3157, 'lng' => 123.8854],
        'Dumaguete City' => ['province' => 'Negros Oriental', 'lat' => 9.3068, 'lng' => 123.3054],
        'Quezon City' => ['province' => 'Metro Manila', 'lat' => 14.6760, 'lng' => 121.0437],
        'Manila' => ['province' => 'Metro Manila', 'lat' => 14.5995, 'lng' => 120.9842],
        'Makati City' => ['province' => 'Metro Manila', 'lat' => 14.5547, 'lng' => 121.0244],
        'Davao City' => ['province' => 'Davao del Sur', 'lat' => 7.1907, 'lng' => 125.4553],
    ];

    private string $settingKey = '';
    private string $settingValue = '';
    private ?int $updatedBy = null;

    public function getSettingKey(): string { return $this->settingKey; }
    public function setSettingKey(string $settingKey): void { $this->settingKey = trim($settingKey); }

    public function getSettingValue(): string { return $this->settingValue; }
    public function setSettingValue(string $settingValue): void { $this->settingValue = trim($settingValue); }

    public function getUpdatedBy(): ?int { return $this->updatedBy; }
    public function setUpdatedBy(?int $updatedBy): void { $this->updatedBy = $updatedBy; }

    public function getDeliveryRate(): float
    {
        try {
            $stmt = $this->db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'delivery_rate' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            return $val !== false ? (float) $val : 0.00;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load delivery rate.');
        }
    }

    public function getRateDetails(): array
    {
        try {
            $sql = "SELECT s.setting_key, s.setting_value, s.updated_at, u.full_name AS updated_by_name
                    FROM settings s
                    LEFT JOIN users u ON u.user_id = s.updated_by
                    WHERE s.setting_key = 'delivery_rate'
                    LIMIT 1";
            $row = $this->db->query($sql)->fetch();
            return $row ?: ['setting_key' => 'delivery_rate', 'setting_value' => '0.00', 'updated_at' => null, 'updated_by_name' => 'System'];
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load setting details.');
        }
    }

    public function updateDeliveryRate(float $rate, int $userId): void
    {
        if ($rate < 0) {
            throw new RuntimeException('Delivery rate cannot be negative.');
        }

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO settings (setting_key, setting_value, updated_by, updated_at)
                 VALUES ('delivery_rate', :val, :uid, NOW())
                 ON CONFLICT (setting_key)
                 DO UPDATE SET setting_value = EXCLUDED.setting_value,
                               updated_by = EXCLUDED.updated_by,
                               updated_at = NOW()"
            );
            $stmt->execute([
                ':val' => number_format($rate, 2, '.', ''),
                ':uid' => $userId,
            ]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update delivery rate.');
        }
    }

    public function getDailyQuota(): int
    {
        try {
            $stmt = $this->db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'daily_quota' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            return $val !== false ? max(1, (int) $val) : 10;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load daily quota.');
        }
    }

    public function updateDailyQuota(int $quota, int $userId): void
    {
        if ($quota < 1) {
            throw new RuntimeException('Daily quota must be at least 1 delivery.');
        }

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO settings (setting_key, setting_value, updated_by, updated_at)
                 VALUES ('daily_quota', :val, :uid, NOW())
                 ON CONFLICT (setting_key)
                 DO UPDATE SET setting_value = EXCLUDED.setting_value,
                               updated_by = EXCLUDED.updated_by,
                               updated_at = NOW()"
            );
            $stmt->execute([
                ':val' => (string) $quota,
                ':uid' => $userId,
            ]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update daily quota.');
        }
    }

    public function getAddressRetentionPolicy(): string
    {
        try {
            $stmt = $this->db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'address_retention_policy' LIMIT 1");
            $stmt->execute();
            $val = (string) ($stmt->fetchColumn() ?: 'retain');
            return array_key_exists($val, self::ADDRESS_RETENTION_POLICIES) ? $val : 'retain';
        } catch (PDOException $e) {
            return 'retain';
        }
    }

    public function getAddressRetentionDays(): int
    {
        try {
            $stmt = $this->db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'address_retention_days' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            return $val !== false ? max(1, min(365, (int) $val)) : 30;
        } catch (PDOException $e) {
            return 30;
        }
    }

    public function updateAddressPrivacyPolicy(string $policy, int $days, int $userId): void
    {
        if (!array_key_exists($policy, self::ADDRESS_RETENTION_POLICIES)) {
            throw new RuntimeException('Invalid address retention policy selected.');
        }
        $safeDays = max(1, min(365, $days));

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO settings (setting_key, setting_value, updated_by, updated_at)
                 VALUES (:k, :v, :uid, NOW())
                 ON CONFLICT (setting_key)
                 DO UPDATE SET setting_value = EXCLUDED.setting_value,
                               updated_by = EXCLUDED.updated_by,
                               updated_at = NOW()"
            );
            $stmt->execute([':k' => 'address_retention_policy', ':v' => $policy, ':uid' => $userId]);
            $stmt->execute([':k' => 'address_retention_days', ':v' => (string) $safeDays, ':uid' => $userId]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to save address privacy policy.');
        }
    }

    /**
     * Load the administrator-configured operating service area (defaults to Cadiz City, Negros Occidental, Philippines).
     */
    public function getServiceAreaConfig(): array
    {
        $defaults = [
            'country_code' => 'ph',
            'country_name' => 'Philippines',
            'province' => 'Negros Occidental',
            'city' => 'Cadiz City',
            'barangays' => '',
            'center_lat' => 10.9500,
            'center_lng' => 123.3000,
            'radius_km' => 15.0,
            'strict_bounds' => true,
        ];

        try {
            $stmt = $this->db->query(
                "SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'service_%'"
            );
            $rows = $stmt->fetchAll();
            $map = [];
            foreach ($rows as $r) {
                $map[$r['setting_key']] = trim((string) $r['setting_value']);
            }

            $countryCode = strtolower($map['service_country_code'] ?? $defaults['country_code']);
            if (!preg_match('/^[a-z]{2}$/', $countryCode)) {
                $countryCode = 'ph';
            }
            $lat = isset($map['service_center_lat']) && is_numeric($map['service_center_lat'])
                ? (float) $map['service_center_lat']
                : $defaults['center_lat'];
            $lng = isset($map['service_center_lng']) && is_numeric($map['service_center_lng'])
                ? (float) $map['service_center_lng']
                : $defaults['center_lng'];
            $radiusKm = isset($map['service_radius_km']) && is_numeric($map['service_radius_km'])
                ? max(2.0, min(60.0, (float) $map['service_radius_km']))
                : $defaults['radius_km'];

            return [
                'country_code' => $countryCode,
                'country_name' => ($map['service_country_name'] ?? '') !== '' ? $map['service_country_name'] : $defaults['country_name'],
                'province' => ($map['service_province'] ?? '') !== '' ? $map['service_province'] : $defaults['province'],
                'city' => ($map['service_city'] ?? '') !== '' ? $map['service_city'] : $defaults['city'],
                'barangays' => $map['service_barangays'] ?? '',
                'center_lat' => $lat,
                'center_lng' => $lng,
                'radius_km' => $radiusKm,
                'strict_bounds' => ($map['service_strict_bounds'] ?? '1') !== '0',
                'source' => 'admin_config',
            ];
        } catch (PDOException $e) {
            return array_merge($defaults, ['source' => 'default_fallback']);
        }
    }

    /**
     * Save administrator-configured operating service area (Country, Province, City/Municipality, Barangays, Center, Radius).
     */
    public function updateServiceAreaConfig(array $data, int $userId): void
    {
        $countryCode = strtolower(trim((string) ($data['country_code'] ?? 'ph')));
        if (!preg_match('/^[a-z]{2}$/', $countryCode)) {
            $countryCode = 'ph';
        }
        $countryName = trim((string) ($data['country_name'] ?? 'Philippines')) ?: 'Philippines';
        $province = trim((string) ($data['province'] ?? ''));
        $city = trim((string) ($data['city'] ?? ''));
        $barangays = trim((string) ($data['barangays'] ?? ''));
        $radiusKm = isset($data['radius_km']) && is_numeric($data['radius_km'])
            ? max(2.0, min(60.0, (float) $data['radius_km']))
            : 15.0;
        $strictBounds = !empty($data['strict_bounds']) ? '1' : '0';

        if ($city === '' || $province === '') {
            throw new RuntimeException('Operating province and municipality/city are required.');
        }

        $lat = isset($data['center_lat']) && $data['center_lat'] !== '' && is_numeric($data['center_lat'])
            ? (float) $data['center_lat']
            : null;
        $lng = isset($data['center_lng']) && $data['center_lng'] !== '' && is_numeric($data['center_lng'])
            ? (float) $data['center_lng']
            : null;

        // Resolve coordinates from presets or country-restricted geocoder if omitted
        if ($lat === null || $lng === null) {
            foreach (self::PH_CITY_PRESETS as $presetCity => $meta) {
                if (strcasecmp($presetCity, $city) === 0) {
                    $lat = $meta['lat'];
                    $lng = $meta['lng'];
                    break;
                }
            }
        }
        if ($lat === null || $lng === null) {
            $resolved = (new StoreDiscoveryService())->resolveCityCenter($city, $province, $countryCode);
            if ($resolved !== null) {
                $lat = $resolved['lat'];
                $lng = $resolved['lng'];
            } else {
                throw new RuntimeException("Could not determine map coordinates for {$city}, {$province}. Please enter the center latitude and longitude manually.");
            }
        }

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new RuntimeException('Service area center coordinates are out of range.');
        }

        $pairs = [
            'service_country_code' => $countryCode,
            'service_country_name' => $countryName,
            'service_province' => $province,
            'service_city' => $city,
            'service_barangays' => mb_substr($barangays, 0, 250),
            'service_center_lat' => number_format($lat, 6, '.', ''),
            'service_center_lng' => number_format($lng, 6, '.', ''),
            'service_radius_km' => (string) round($radiusKm, 1),
            'service_strict_bounds' => $strictBounds,
        ];

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO settings (setting_key, setting_value, updated_by, updated_at)
                 VALUES (:k, :v, :uid, NOW())
                 ON CONFLICT (setting_key)
                 DO UPDATE SET setting_value = EXCLUDED.setting_value,
                               updated_by = EXCLUDED.updated_by,
                               updated_at = NOW()"
            );
            foreach ($pairs as $k => $v) {
                $stmt->execute([':k' => $k, ':v' => $v, ':uid' => $userId]);
            }
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update service area configuration.');
        }
    }

    /**
     * Load configurable tax settings. Tax is NEVER added arbitrarily unless enabled by Admin.
     *
     * @return array{enabled: bool, rate_percent: float, label: string}
     */
    public function getTaxConfig(): array
    {
        try {
            $stmt = $this->db->query(
                "SELECT setting_key, setting_value FROM settings
                 WHERE setting_key IN ('tax_enabled', 'tax_rate_percent', 'tax_label')"
            );
            $map = [];
            foreach ($stmt->fetchAll() as $row) {
                $map[$row['setting_key']] = trim((string) $row['setting_value']);
            }
            $enabled = ($map['tax_enabled'] ?? '0') === '1';
            $rate = isset($map['tax_rate_percent']) && is_numeric($map['tax_rate_percent'])
                ? max(0.0, min(50.0, (float) $map['tax_rate_percent']))
                : 0.0;
            $label = ($map['tax_label'] ?? '') !== '' ? $map['tax_label'] : 'VAT';
            return [
                'enabled' => $enabled && $rate > 0,
                'raw_enabled' => $enabled,
                'rate_percent' => $rate,
                'label' => $label,
            ];
        } catch (PDOException) {
            return ['enabled' => false, 'raw_enabled' => false, 'rate_percent' => 0.0, 'label' => 'VAT'];
        }
    }

    public function getHubRemittancePercent(): float
    {
        try {
            $val = $this->db->query("SELECT setting_value FROM settings WHERE setting_key = 'hub_remittance_percent' LIMIT 1")->fetchColumn();
            return ($val !== false && is_numeric($val)) ? max(0.0, min(50.0, (float) $val)) : 10.0;
        } catch (PDOException) {
            return 10.0;
        }
    }

    public function getRiderAvailabilityTimeoutMin(): int
    {
        try {
            $val = $this->db->query("SELECT setting_value FROM settings WHERE setting_key = 'rider_availability_timeout_min' LIMIT 1")->fetchColumn();
            return ($val !== false && is_numeric($val)) ? max(15, min(720, (int) $val)) : 120;
        } catch (PDOException) {
            return 120;
        }
    }

    public function getOrderOfferTimeoutMin(): int
    {
        try {
            $val = $this->db->query("SELECT setting_value FROM settings WHERE setting_key = 'order_offer_timeout_min' LIMIT 1")->fetchColumn();
            return ($val !== false && is_numeric($val)) ? max(3, min(120, (int) $val)) : 15;
        } catch (PDOException) {
            return 15;
        }
    }

    public function getOperationsConfig(): array
    {
        $tax = $this->getTaxConfig();
        return [
            'tax_enabled' => $tax['raw_enabled'],
            'tax_rate_percent' => $tax['rate_percent'],
            'tax_label' => $tax['label'],
            'hub_remittance_percent' => $this->getHubRemittancePercent(),
            'rider_availability_timeout_min' => $this->getRiderAvailabilityTimeoutMin(),
            'order_offer_timeout_min' => $this->getOrderOfferTimeoutMin(),
        ];
    }

    public function updateTaxAndOperationsConfig(array $data, int $userId): void
    {
        $taxEnabled = !empty($data['tax_enabled']) ? '1' : '0';
        $taxRate = isset($data['tax_rate_percent']) && is_numeric($data['tax_rate_percent'])
            ? max(0.0, min(50.0, (float) $data['tax_rate_percent']))
            : 0.0;
        $taxLabel = trim((string) ($data['tax_label'] ?? 'VAT')) ?: 'VAT';
        $hubRemit = isset($data['hub_remittance_percent']) && is_numeric($data['hub_remittance_percent'])
            ? max(0.0, min(50.0, (float) $data['hub_remittance_percent']))
            : 10.0;
        $availTimeout = isset($data['rider_availability_timeout_min']) && is_numeric($data['rider_availability_timeout_min'])
            ? max(15, min(720, (int) $data['rider_availability_timeout_min']))
            : 120;
        $offerTimeout = isset($data['order_offer_timeout_min']) && is_numeric($data['order_offer_timeout_min'])
            ? max(3, min(120, (int) $data['order_offer_timeout_min']))
            : 15;

        $pairs = [
            'tax_enabled' => $taxEnabled,
            'tax_rate_percent' => number_format($taxRate, 2, '.', ''),
            'tax_label' => mb_substr($taxLabel, 0, 30),
            'hub_remittance_percent' => number_format($hubRemit, 2, '.', ''),
            'rider_availability_timeout_min' => (string) $availTimeout,
            'order_offer_timeout_min' => (string) $offerTimeout,
        ];

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO settings (setting_key, setting_value, updated_by, updated_at)
                 VALUES (:k, :v, :uid, NOW())
                 ON CONFLICT (setting_key)
                 DO UPDATE SET setting_value = EXCLUDED.setting_value,
                               updated_by = EXCLUDED.updated_by,
                               updated_at = NOW()"
            );
            foreach ($pairs as $k => $v) {
                $stmt->execute([':k' => $k, ':v' => $v, ':uid' => $userId]);
            }
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update tax and operations settings.');
        }
    }

    /**
     * Resolve the active geographic service context following strict priority:
     * 1. Rider-selected service area (session override, if set)
     * 2. Administrator-configured operating service area (database settings)
     */
    public static function getActiveServiceArea(): array
    {
        $adminArea = (new self())->getServiceAreaConfig();
        $riderOverride = Session::getRiderServiceArea();
        if ($riderOverride !== null && !empty($riderOverride['city']) && isset($riderOverride['center_lat'], $riderOverride['center_lng'])) {
            return array_merge($adminArea, $riderOverride, [
                'country_code' => $adminArea['country_code'],
                'country_name' => $adminArea['country_name'],
                'source' => 'rider_selected',
            ]);
        }
        return $adminArea;
    }
}
