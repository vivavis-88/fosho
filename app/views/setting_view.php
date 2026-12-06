<?php
$area = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
$presets = $cityPresets ?? Setting::PH_CITY_PRESETS;
?>

<?php require BASE_PATH . '/app/views/layout/preferences_card.php'; ?>

<!-- 1. Configurable Operating Service Area (Enforces Philippine & City-Level Location Search) -->
<div class="card anim-in">
    <h2 data-i18n-text="Operating Service Area (Location Search Restriction)">Operating Service Area (Location Search Restriction)</h2>
    <p class="muted" style="margin-bottom:var(--s4);">
        All store, product-location, and customer-address searches are restricted to this country and operating area so unrelated locations from outside the Philippines or distant cities are excluded.
    </p>

    <form method="post" action="index.php?page=settings&action=updateServiceArea" id="serviceAreaForm"
          data-confirm="Save updated operating service area? Store and address searches will enforce this geographic boundary."
          data-confirm-title="Save Operating Service Area">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">

        <div class="form-grid">
            <div class="form-group">
                <label for="sa_preset">Quick Philippine City Preset (Optional)</label>
                <select id="sa_preset" class="f">
                    <option value="">— Select preset to autofill —</option>
                    <?php foreach ($presets as $cName => $cMeta): ?>
                        <option value="<?= htmlspecialchars($cName) ?>"
                                data-province="<?= htmlspecialchars($cMeta['province']) ?>"
                                data-lat="<?= htmlspecialchars((string) $cMeta['lat']) ?>"
                                data-lng="<?= htmlspecialchars((string) $cMeta['lng']) ?>"
                                <?= (strcasecmp((string) ($area['city'] ?? ''), $cName) === 0) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cName . ' — ' . $cMeta['province']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="service_country_name">Country *</label>
                <input type="text" id="service_country_name" name="service_country_name"
                       value="<?= htmlspecialchars((string) ($area['country_name'] ?? 'Philippines')) ?>" required>
                <input type="hidden" name="service_country_code" value="<?= htmlspecialchars((string) ($area['country_code'] ?? 'ph')) ?>">
            </div>

            <div class="form-group">
                <label for="service_province">Province *</label>
                <input type="text" id="service_province" name="service_province"
                       value="<?= htmlspecialchars((string) ($area['province'] ?? 'Negros Occidental')) ?>"
                       placeholder="e.g. Negros Occidental" required>
            </div>

            <div class="form-group">
                <label for="service_city">Municipality / City *</label>
                <input type="text" id="service_city" name="service_city"
                       value="<?= htmlspecialchars((string) ($area['city'] ?? 'Cadiz City')) ?>"
                       placeholder="e.g. Cadiz City" required>
            </div>

            <div class="form-group full">
                <label for="service_barangays">Barangay Coverage (Optional, comma-separated)</label>
                <input type="text" id="service_barangays" name="service_barangays"
                       value="<?= htmlspecialchars((string) ($area['barangays'] ?? '')) ?>"
                       placeholder="e.g. Zone 1, Zone 2, Zone 3, Zone 4, Zone 5, Zone 6, Daga, Burgos">
            </div>

            <div class="form-group">
                <label for="service_center_lat">Area Center Latitude</label>
                <input type="number" step="0.000001" id="service_center_lat" name="service_center_lat"
                       value="<?= htmlspecialchars(number_format((float) ($area['center_lat'] ?? 10.95), 6, '.', '')) ?>"
                       placeholder="Auto-resolved if blank">
            </div>

            <div class="form-group">
                <label for="service_center_lng">Area Center Longitude</label>
                <input type="number" step="0.000001" id="service_center_lng" name="service_center_lng"
                       value="<?= htmlspecialchars(number_format((float) ($area['center_lng'] ?? 123.30), 6, '.', '')) ?>"
                       placeholder="Auto-resolved if blank">
            </div>

            <div class="form-group">
                <label for="service_radius_km">Local Search Radius (km) *</label>
                <input type="number" step="1" min="2" max="60" id="service_radius_km" name="service_radius_km"
                       value="<?= (int) round((float) ($area['radius_km'] ?? 15)) ?>" required>
            </div>

            <div class="form-group" style="justify-content:flex-end;">
                <label class="checkline">
                    <input type="checkbox" name="service_strict_bounds" value="1" <?= !empty($area['strict_bounds']) ? 'checked' : '' ?>>
                    Enforce strict city &amp; radius boundary validation
                </label>
            </div>
        </div>

        <div class="btns" style="margin-top:var(--s4);">
            <button type="submit" class="btn" data-i18n-text="Save Service Area">Save Service Area</button>
        </div>
    </form>
</div>

<script>
(function(){
  var sel = document.getElementById('sa_preset');
  if (!sel) return;
  sel.addEventListener('change', function(){
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return;
    document.getElementById('service_city').value = opt.value;
    document.getElementById('service_province').value = opt.getAttribute('data-province') || '';
    document.getElementById('service_center_lat').value = opt.getAttribute('data-lat') || '';
    document.getElementById('service_center_lng').value = opt.getAttribute('data-lng') || '';
  });
})();
</script>

<!-- 2. Delivery Rate, Daily Quota & Address Privacy Policy -->
<div class="card anim-in">
    <h2 data-i18n-text="Rate, Daily Quota & Address Privacy Policy">Rate, Daily Quota &amp; Address Privacy Policy</h2>
    <p class="muted" style="margin-bottom:var(--s4);">
        When a delivery is verified, the current delivery rate is copied into <code>deliveries.rate_applied</code> so past earnings remain locked.
        Customer delivery addresses are always retained while an order is active and follow the configured privacy retention policy after completion.
    </p>

    <?php if (!empty($errors['db'])): ?>
        <div class="alert-box error"><span><?= htmlspecialchars($errors['db']) ?></span></div>
    <?php endif; ?>

    <form method="post" action="index.php?page=settings&action=update" data-validate="true"
          data-confirm="Save updated delivery rate, daily rider quota, and address privacy retention policy?" data-confirm-title="Save Settings" novalidate>
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">

        <div class="form-grid">
            <div class="form-group">
                <label for="delivery_rate">Delivery Rate (PHP) *</label>
                <input type="number" step="0.01" min="0" id="delivery_rate" name="delivery_rate"
                       value="<?= htmlspecialchars($rateInfo['setting_value'] ?? '0.00') ?>"
                       data-label="Delivery rate" required>
                <?php if (!empty($errors['delivery_rate'])): ?>
                    <span class="field-error"><?= htmlspecialchars($errors['delivery_rate']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="daily_quota">Daily Rider Quota (Verified Deliveries / Day) *</label>
                <input type="number" step="1" min="1" id="daily_quota" name="daily_quota"
                       value="<?= (int) ($dailyQuota ?? 10) ?>"
                       data-label="Daily rider quota" required>
                <?php if (!empty($errors['daily_quota'])): ?>
                    <span class="field-error"><?= htmlspecialchars($errors['daily_quota']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="address_retention_policy" data-i18n-text="Customer Delivery Address Retention Policy *">Customer Delivery Address Retention Policy *</label>
                <select id="address_retention_policy" name="address_retention_policy" class="f">
                    <?php foreach (($retentionPolicies ?? Setting::ADDRESS_RETENTION_POLICIES) as $pKey => $pLabel): ?>
                        <option value="<?= htmlspecialchars($pKey) ?>" <?= (($addressRetentionPolicy ?? 'retain') === $pKey) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['address_retention_policy'])): ?>
                    <span class="field-error"><?= htmlspecialchars($errors['address_retention_policy']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="address_retention_days" data-i18n-text="Retention Window (Days after completion)">Retention Window (Days after completion)</label>
                <input type="number" step="1" min="1" max="365" id="address_retention_days" name="address_retention_days"
                       value="<?= (int) ($addressRetentionDays ?? 30) ?>"
                       data-label="Retention days">
                <span class="muted" style="font-size:11.5px;">Used when policy is set to "Retain for configured days".</span>
                <?php if (!empty($errors['address_retention_days'])): ?>
                    <span class="field-error"><?= htmlspecialchars($errors['address_retention_days']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group full">
                <span class="muted">
                    Last updated by: <b><?= htmlspecialchars($rateInfo['updated_by_name'] ?? 'System') ?></b>
                    <?php if (!empty($rateInfo['updated_at'])): ?>
                        &middot; <?= date('M d, Y H:i', strtotime($rateInfo['updated_at'])) ?>
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <div class="btns" style="margin-top:var(--s4);">
            <button type="submit" class="btn" data-i18n-text="Save Settings">Save Settings</button>
        </div>
    </form>
</div>

<!-- 3. Address Privacy Safeguards & Retention Execution -->
<div class="card anim-in">
    <div class="ws-panel-head" style="margin-bottom:var(--s3);">
        <div>
            <h2 style="margin:0;" data-i18n-text="Address Privacy Safeguards">Address Privacy Safeguards</h2>
            <p class="muted" style="font-size:12.5px;margin-top:3px;">
                Precise residential addresses are stored separately in <code>order_delivery_addresses</code> and never written into permanent event history logs.
                Anonymizing or deleting a precise address after delivery preserves rider earnings, <code>rate_applied</code>, expenses, and required audit records.
            </p>
        </div>
    </div>

    <div class="ws-fin-strip" style="margin-bottom:var(--s3);">
        <div>
            <span class="muted">Completed (Address Retained)</span>
            <strong class="mono"><?= (int) ($privacyCounts['completed_retained'] ?? 0) ?></strong>
        </div>
        <div>
            <span class="muted">Anonymized (Locality Only)</span>
            <strong class="mono"><?= (int) ($privacyCounts['anonymized_count'] ?? 0) ?></strong>
        </div>
        <div>
            <span class="muted">Deleted per Policy</span>
            <strong class="mono"><?= (int) ($privacyCounts['deleted_count'] ?? 0) ?></strong>
        </div>
    </div>

    <form method="post" action="index.php?page=settings&action=applyRetentionPolicy"
          data-confirm="Apply the currently saved address retention policy to all eligible completed orders? Active orders, earnings, and financial audit records will not be affected."
          data-confirm-title="Apply Address Privacy Policy">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
        <button type="submit" class="btn alt sm" data-i18n-text="Apply Retention Policy to Completed Orders">
            Apply Retention Policy to Completed Orders
        </button>
    </form>
</div>

<!-- 4. Tax, Hub Remittance & Rider Availability / Order Offer Timeouts -->
<?php $ops = $opsConfig ?? []; ?>
<div class="card anim-in">
    <h2>Tax, Hub Remittance &amp; Assignment Timeouts</h2>
    <p class="muted" style="margin-bottom:var(--s4);">
        Tax is NEVER added arbitrarily to receipts unless explicitly enabled below. Availability and offer timeouts keep customer rider lists accurate.
    </p>

    <form method="post" action="index.php?page=settings&action=updateTaxAndOperations">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
        <div class="form-grid">
            <div class="form-group" style="justify-content:flex-end;">
                <label class="checkline">
                    <input type="checkbox" name="tax_enabled" value="1" <?= !empty($ops['tax_enabled']) ? 'checked' : '' ?>>
                    Enable Tax on Transaction Receipts
                </label>
            </div>
            <div class="form-group">
                <label for="tax_label">Tax Label</label>
                <input type="text" id="tax_label" name="tax_label" value="<?= htmlspecialchars((string) ($ops['tax_label'] ?? 'VAT')) ?>" maxlength="30">
            </div>
            <div class="form-group">
                <label for="tax_rate_percent">Tax Rate (%)</label>
                <input type="number" step="0.01" min="0" max="50" id="tax_rate_percent" name="tax_rate_percent"
                       value="<?= htmlspecialchars(number_format((float) ($ops['tax_rate_percent'] ?? 0), 2, '.', '')) ?>">
            </div>
            <div class="form-group">
                <label for="hub_remittance_percent">Default Hub Remittance (%)</label>
                <input type="number" step="0.01" min="0" max="50" id="hub_remittance_percent" name="hub_remittance_percent"
                       value="<?= htmlspecialchars(number_format((float) ($ops['hub_remittance_percent'] ?? 10), 2, '.', '')) ?>">
            </div>
            <div class="form-group">
                <label for="rider_availability_timeout_min">Rider Availability Session Timeout (minutes)</label>
                <input type="number" step="5" min="15" max="720" id="rider_availability_timeout_min" name="rider_availability_timeout_min"
                       value="<?= (int) ($ops['rider_availability_timeout_min'] ?? 120) ?>">
            </div>
            <div class="form-group">
                <label for="order_offer_timeout_min">Preferred Rider Offer Timeout (minutes)</label>
                <input type="number" step="1" min="3" max="120" id="order_offer_timeout_min" name="order_offer_timeout_min"
                       value="<?= (int) ($ops['order_offer_timeout_min'] ?? 15) ?>">
            </div>
        </div>
        <div class="btns" style="margin-top:var(--s4);">
            <button type="submit" class="btn">Save Tax &amp; Operations Settings</button>
        </div>
    </form>
</div>

<!-- 5. Gmail SMTP Status -->
<div class="card anim-in">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--s3);gap:10px;flex-wrap:wrap;">
        <h2 style="margin:0;">Gmail SMTP Notification Status</h2>
        <span class="st-tag st-<?= !empty($mailConfigured) ? 'ok' : 'warn' ?>">
            <span class="st-dot"></span><?= !empty($mailConfigured) ? 'Live Gmail SMTP Active' : 'Local Log Mode' ?>
        </span>
    </div>
    <p class="muted">
        <?php if (!empty($mailConfigured)): ?>
            Gmail SMTP credentials are configured in <code>config/mail.php</code>. Rider approval and rejection emails will be sent directly to each applicant's Gmail.
        <?php else: ?>
            To send live Gmail notifications when approving rider applications, enter your Gmail address and 16-character Google App Password in <code>config/mail.php</code>. Until then, outgoing notifications are safely logged to <code>storage/mail_log.txt</code>.
        <?php endif; ?>
    </p>
    <p class="muted" style="margin-top:10px;">
        <span data-i18n-text="Admin 2FA codes are sent to">Admin 2FA codes are sent to</span>:
        <code><?= htmlspecialchars($admin2faEmail ?? Config::admin2faEmail()) ?></code>
        (<span data-i18n-text="configured via ADMIN_2FA_EMAIL in config/app.php">configured via ADMIN_2FA_EMAIL in config/app.php</span>).
    </p>
</div>
