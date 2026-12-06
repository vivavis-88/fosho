<?php

declare(strict_types=1);

class SettingController extends BaseController
{
    public function index(): void
    {
        $this->requireAdmin();
        $settingModel = new Setting();

        $this->render('setting_view', [
            'pageTitle' => 'Operations Settings',
            'pageSubtitle' => 'Configure operating service area, payout rate, daily quota, address privacy, and notifications',
            'rateInfo' => $settingModel->getRateDetails(),
            'dailyQuota' => $settingModel->getDailyQuota(),
            'serviceArea' => $settingModel->getServiceAreaConfig(),
            'cityPresets' => Setting::PH_CITY_PRESETS,
            'addressRetentionPolicy' => $settingModel->getAddressRetentionPolicy(),
            'addressRetentionDays' => $settingModel->getAddressRetentionDays(),
            'retentionPolicies' => Setting::ADDRESS_RETENTION_POLICIES,
            'privacyCounts' => (new CustomerAddress())->getPrivacySummaryCounts(),
            'opsConfig' => $settingModel->getOperationsConfig(),
            'mailConfigured' => (new Mailer())->isConfigured(),
            'admin2faEmail' => Config::admin2faEmail(),
            'csrfToken' => Session::csrfToken(),
            'errors' => [],
        ]);
    }

    public function updateServiceArea(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=settings');
        }
        $this->requireCsrf('index.php?page=settings');

        try {
            (new Setting())->updateServiceAreaConfig([
                'country_code' => $_POST['service_country_code'] ?? 'ph',
                'country_name' => $_POST['service_country_name'] ?? 'Philippines',
                'province' => $_POST['service_province'] ?? '',
                'city' => $_POST['service_city'] ?? '',
                'barangays' => $_POST['service_barangays'] ?? '',
                'center_lat' => $_POST['service_center_lat'] ?? '',
                'center_lng' => $_POST['service_center_lng'] ?? '',
                'radius_km' => $_POST['service_radius_km'] ?? 15,
                'strict_bounds' => !empty($_POST['service_strict_bounds']),
            ], (int) Session::userId());
            Session::clearRiderServiceArea();
            Session::setFlash('success', 'Operating service area updated. All store and customer address searches will enforce this geographic boundary.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=settings');
    }

    public function update(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=settings');
        }
        $this->requireCsrf('index.php?page=settings');

        $rateRaw = trim($_POST['delivery_rate'] ?? '');
        $quotaRaw = trim($_POST['daily_quota'] ?? '10');
        $retentionPolicy = trim((string) ($_POST['address_retention_policy'] ?? 'retain'));
        $retentionDaysRaw = trim((string) ($_POST['address_retention_days'] ?? '30'));

        $validator = new Validator();
        $validator->required('delivery_rate', $rateRaw, 'Delivery rate')
                  ->positiveNumber('delivery_rate', $rateRaw, 'Delivery rate')
                  ->required('daily_quota', $quotaRaw, 'Daily rider quota')
                  ->positiveNumber('daily_quota', $quotaRaw, 'Daily rider quota');

        if ($quotaRaw !== '' && is_numeric($quotaRaw) && (int) $quotaRaw < 1) {
            $validator->addError('daily_quota', 'Daily rider quota must be at least 1.');
        }
        if (!array_key_exists($retentionPolicy, Setting::ADDRESS_RETENTION_POLICIES)) {
            $validator->addError('address_retention_policy', 'Select a valid address privacy retention policy.');
        }
        if (!is_numeric($retentionDaysRaw) || (int) $retentionDaysRaw < 1 || (int) $retentionDaysRaw > 365) {
            $validator->addError('address_retention_days', 'Retention days must be between 1 and 365.');
        }

        $settingModel = new Setting();

        if ($validator->fails()) {
            $this->render('setting_view', [
                'pageTitle' => 'Operations Settings',
                'pageSubtitle' => 'Configure operating service area, payout rate, daily quota, address privacy, and notifications',
                'rateInfo' => $settingModel->getRateDetails(),
                'dailyQuota' => (int) $quotaRaw,
                'serviceArea' => $settingModel->getServiceAreaConfig(),
                'cityPresets' => Setting::PH_CITY_PRESETS,
                'addressRetentionPolicy' => $retentionPolicy,
                'addressRetentionDays' => (int) $retentionDaysRaw,
                'retentionPolicies' => Setting::ADDRESS_RETENTION_POLICIES,
                'privacyCounts' => (new CustomerAddress())->getPrivacySummaryCounts(),
                'opsConfig' => $settingModel->getOperationsConfig(),
                'mailConfigured' => (new Mailer())->isConfigured(),
                'admin2faEmail' => Config::admin2faEmail(),
                'csrfToken' => Session::csrfToken(),
                'errors' => $validator->errors(),
            ]);
            return;
        }

        try {
            $uid = (int) Session::userId();
            $settingModel->updateDeliveryRate((float) $rateRaw, $uid);
            $settingModel->updateDailyQuota((int) $quotaRaw, $uid);
            $settingModel->updateAddressPrivacyPolicy($retentionPolicy, (int) $retentionDaysRaw, $uid);
            Session::setFlash('success', 'Settings updated. Delivery rate, quota targets, and address privacy policy have been saved.');
            $this->redirect('index.php?page=settings');
        } catch (RuntimeException $e) {
            $this->render('setting_view', [
                'pageTitle' => 'Operations Settings',
                'pageSubtitle' => 'Configure operating service area, payout rate, daily quota, address privacy, and notifications',
                'rateInfo' => $settingModel->getRateDetails(),
                'dailyQuota' => (int) $quotaRaw,
                'serviceArea' => $settingModel->getServiceAreaConfig(),
                'cityPresets' => Setting::PH_CITY_PRESETS,
                'addressRetentionPolicy' => $retentionPolicy,
                'addressRetentionDays' => (int) $retentionDaysRaw,
                'retentionPolicies' => Setting::ADDRESS_RETENTION_POLICIES,
                'privacyCounts' => (new CustomerAddress())->getPrivacySummaryCounts(),
                'opsConfig' => $settingModel->getOperationsConfig(),
                'mailConfigured' => (new Mailer())->isConfigured(),
                'admin2faEmail' => Config::admin2faEmail(),
                'csrfToken' => Session::csrfToken(),
                'errors' => ['db' => $e->getMessage()],
            ]);
        }
    }

    public function applyRetentionPolicy(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=settings');
        }
        $this->requireCsrf('index.php?page=settings');

        try {
            $count = (new CustomerAddress())->applyRetentionPolicy((int) Session::userId());
            if ($count > 0) {
                Session::setFlash('success', "Address privacy retention policy applied to {$count} completed order(s). Delivery totals, earnings, and audit records were preserved.");
            } else {
                Session::setFlash('success', 'No completed orders required address redaction under the currently configured retention policy.');
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=settings');
    }

    public function updateTaxAndOperations(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=settings');
        }
        $this->requireCsrf('index.php?page=settings');

        try {
            (new Setting())->updateTaxAndOperationsConfig([
                'tax_enabled' => !empty($_POST['tax_enabled']),
                'tax_rate_percent' => $_POST['tax_rate_percent'] ?? 0,
                'tax_label' => $_POST['tax_label'] ?? 'VAT',
                'hub_remittance_percent' => $_POST['hub_remittance_percent'] ?? 10,
                'rider_availability_timeout_min' => $_POST['rider_availability_timeout_min'] ?? 120,
                'order_offer_timeout_min' => $_POST['order_offer_timeout_min'] ?? 15,
            ], (int) Session::userId());
            Session::setFlash('success', 'Tax, remittance, and rider availability/offer timeout settings updated.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=settings');
    }
}
