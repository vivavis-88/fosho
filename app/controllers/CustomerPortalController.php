<?php

declare(strict_types=1);

class CustomerPortalController extends BaseController
{
    private function currentCustomerId(): int
    {
        $this->requireCustomer();
        $cid = Session::customerId();
        if (!$cid) {
            $cust = (new Customer())->findByUserId((int) Session::userId());
            if ($cust) {
                $cid = (int) $cust['customer_id'];
                $_SESSION['user']['customer_id'] = $cid;
            }
        }
        if (!$cid) {
            Session::setFlash('error', 'Your customer profile is not linked yet. Please contact support.');
            $this->redirect('index.php?page=dashboard');
        }
        return $cid;
    }

    public function index(): void
    {
        $customerId = $this->currentCustomerId();
        $orderModel = new CustomerOrder();
        $orders = $orderModel->getForCustomer($customerId, false);
        $convModel = new OrderConversation();
        $notifications = $convModel->getUnreadNotifications((int) Session::userId(), 8);

        $activeOrders = array_values(array_filter(
            $orders,
            fn(array $o): bool => !in_array($o['status'], ['Delivered', 'Cancelled'], true)
        ));
        $showArchivedPast = ($_GET['past'] ?? '') === 'archived';
        $allPastOrders = array_values(array_filter(
            $orders,
            fn(array $o): bool => in_array($o['status'], ['Delivered', 'Cancelled'], true)
        ));
        $hiddenPastOrders = array_values(array_filter($allPastOrders, fn(array $o): bool => !empty($o['customer_hidden_at'])));
        $visiblePastOrders = array_values(array_filter($allPastOrders, fn(array $o): bool => empty($o['customer_hidden_at'])));
        $pastOrders = $showArchivedPast ? $hiddenPastOrders : $visiblePastOrders;
        $inboxFilter = trim((string) ($_GET['inbox'] ?? 'all'));
        $inboxItems = $convModel->getInboxForUser((int) Session::userId(), 'Customer', $customerId, null, $inboxFilter);

        $this->render('customer_orders_view', [
            'pageTitle' => 'My Orders',
            'pageSubtitle' => 'Track active deliveries, message your rider, and review transaction receipts',
            'activeOrders' => $activeOrders,
            'pastOrders' => $pastOrders,
            'visiblePastCount' => count($visiblePastOrders),
            'hiddenPastCount' => count($hiddenPastOrders),
            'showArchivedPast' => $showArchivedPast,
            'inboxItems' => $inboxItems,
            'inboxFilter' => $inboxFilter,
            'notifications' => $notifications,
            'csrfToken' => Session::csrfToken(),
        ]);
    }

    /**
     * Hide, restore, or bulk-archive completed & past orders on the Customer's My Orders page.
     */
    public function toggleHidePastOrder(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal');
        }
        $returnTo = trim((string) ($_POST['return_to'] ?? 'index.php?page=portal'));
        if (!str_starts_with($returnTo, 'index.php')) {
            $returnTo = 'index.php?page=portal';
        }
        $this->requireCsrf($returnTo);

        $orderModel = new CustomerOrder();
        $mode = trim((string) ($_POST['past_op'] ?? 'hide'));
        if ($mode === 'hide_all') {
            $cnt = $orderModel->hideAllPastOrdersForCustomer($customerId);
            Session::setFlash('success', $cnt > 0 ? "Archived {$cnt} past order(s). Receipts remain accessible under Archived." : 'No visible past orders to archive.');
        } else {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $hide = ($mode !== 'restore');
            $ok = $oid > 0 && $orderModel->setCustomerPastOrderHidden($oid, $customerId, $hide);
            if ($ok) {
                Session::setFlash('success', $hide ? 'Order hidden from your past orders list. View anytime under Archived.' : 'Order restored to Completed & Past Orders.');
            }
        }

        $this->redirect($returnTo);
    }

    public function create(): void
    {
        $customerId = $this->currentCustomerId();
        $customer = (new Customer())->find($customerId);
        $savedAddresses = (new CustomerAddress())->getForCustomer($customerId);
        $serviceArea = Setting::getActiveServiceArea();
        $availableRiders = (new Rider())->getAvailableForCustomerSelection();
        $settingModel = new Setting();
        $deliveryRate = $settingModel->getDeliveryRate();
        $taxConfig = $settingModel->getTaxConfig();

        $this->render('customer_order_create_view', [
            'pageTitle' => 'New Order',
            'pageSubtitle' => 'Order groceries, food, medicine, or errands in ' . $serviceArea['city'] . ', ' . $serviceArea['province'],
            'customer' => $customer,
            'savedAddresses' => $savedAddresses,
            'availableRiders' => $availableRiders,
            'serviceArea' => $serviceArea,
            'deliveryRate' => $deliveryRate,
            'taxConfig' => $taxConfig,
            'categories' => Establishment::CATEGORIES,
            'csrfToken' => Session::csrfToken(),
            'submitNonce' => Session::issueFormNonce('customer_order_submit'),
            'loadLeaflet' => true,
            'tileUrl' => Config::mapTileUrl(),
            'tileAttribution' => Config::mapTileAttribution(),
        ]);
    }

    public function store(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal&action=create');
        }
        $this->requireCsrf('index.php?page=portal&action=create');
        $this->guardDuplicateSubmit('customer_order_submit', 'index.php?page=portal');

        $originalNote = trim((string) ($_POST['original_note'] ?? ''));
        $deliveryAddress = trim((string) ($_POST['delivery_address'] ?? ''));
        $savedAddressId = (int) ($_POST['saved_address_id'] ?? 0);

        if ($savedAddressId > 0 && $deliveryAddress === '') {
            $saved = (new CustomerAddress())->find($savedAddressId);
            if ($saved && (int) $saved['customer_id'] === $customerId) {
                $deliveryAddress = (string) $saved['formatted_address'];
                $_POST['street_address'] = $saved['street_address'] ?? '';
                $_POST['barangay'] = $saved['barangay'] ?? '';
                $_POST['city_municipality'] = $saved['city_municipality'] ?? '';
                $_POST['province'] = $saved['province'] ?? '';
                $_POST['landmarks_directions'] = $saved['landmarks_directions'] ?? '';
                $_POST['delivery_lat'] = $saved['latitude'] ?? '';
                $_POST['delivery_lng'] = $saved['longitude'] ?? '';
                $_POST['location_precision'] = $saved['location_precision'] ?? 'saved_profile';
            }
        }

        $validator = new Validator();
        $validator->required('original_note', $originalNote, 'What you need')
                  ->required('delivery_address', $deliveryAddress, 'Delivery address');
        if ($validator->fails()) {
            Session::setFlash('error', $validator->firstError());
            $this->redirect('index.php?page=portal&action=create');
        }

        // Collect reviewed items or automatically organize from natural note
        $items = [];
        $names = $_POST['item_name'] ?? [];
        $qtys = $_POST['item_qty'] ?? [];
        $units = $_POST['item_unit'] ?? [];
        $specs = $_POST['item_specs'] ?? [];
        $brands = $_POST['item_brand'] ?? [];
        $stores = $_POST['item_store'] ?? [];
        $cats = $_POST['item_category'] ?? [];
        $estPrices = $_POST['item_est_price'] ?? [];
        $orderPrefStore = trim((string) ($_POST['preferred_establishment'] ?? ''));

        if (is_array($names) && !empty($names)) {
            foreach ($names as $idx => $rawName) {
                $name = trim((string) $rawName);
                if ($name === '') {
                    continue;
                }
                $qtyVal = isset($qtys[$idx]) && is_numeric($qtys[$idx]) && (float) $qtys[$idx] > 0
                    ? (float) $qtys[$idx]
                    : 1.0;
                $rawPrice = trim((string) ($estPrices[$idx] ?? ''));
                // NEVER interpret an empty price as 0.00!
                $estUnitVal = ($rawPrice !== '' && is_numeric($rawPrice) && (float) $rawPrice > 0)
                    ? (float) $rawPrice
                    : null;
                $itemStore = trim((string) ($stores[$idx] ?? '')) ?: $orderPrefStore;

                $items[] = [
                    'item_name' => $name,
                    'quantity' => $qtyVal,
                    'unit' => $units[$idx] ?? '',
                    'specifications' => $specs[$idx] ?? '',
                    'preferred_brand' => trim((string) ($brands[$idx] ?? '')),
                    'preferred_store' => $itemStore,
                    'suggested_category' => $cats[$idx] ?? 'Other',
                    'estimated_unit_price' => $estUnitVal,
                    'item_source' => 'manual_entry',
                ];
            }
        }
        if (empty($items)) {
            $parsed = OrderNoteParser::parse($originalNote);
            $items = $parsed['items'] ?? [];
            if ($orderPrefStore !== '') {
                foreach ($items as &$pi) {
                    if (empty($pi['preferred_store'])) {
                        $pi['preferred_store'] = $orderPrefStore;
                    }
                }
                unset($pi);
            }
        }

        try {
            $orderId = (new CustomerOrder())->createCustomerSubmittedOrder(
                $customerId,
                (int) Session::userId(),
                [
                    'original_note' => $originalNote,
                    'additional_instructions' => trim((string) ($_POST['additional_instructions'] ?? '')),
                    'delivery_address' => $deliveryAddress,
                    'saved_address_id' => $savedAddressId > 0 ? $savedAddressId : null,
                    'street_address' => $_POST['street_address'] ?? '',
                    'barangay' => $_POST['barangay'] ?? '',
                    'city_municipality' => $_POST['city_municipality'] ?? '',
                    'province' => $_POST['province'] ?? '',
                    'landmarks_directions' => $_POST['landmarks_directions'] ?? '',
                    'delivery_lat' => $_POST['delivery_lat'] ?? '',
                    'delivery_lng' => $_POST['delivery_lng'] ?? '',
                    'location_precision' => $_POST['location_precision'] ?? '',
                    'geocode_provider' => $_POST['geocode_provider'] ?? '',
                    'save_to_customer_profile' => !empty($_POST['save_to_customer_profile']),
                    'address_label' => $_POST['address_label'] ?? 'My Address',
                    'rider_selection_mode' => $_POST['rider_selection_mode'] ?? 'any_available',
                    'preferred_rider_id' => (int) ($_POST['preferred_rider_id'] ?? 0),
                    'estimated_purchase_total' => $_POST['estimated_purchase_total'] ?? 0,
                    'payment_method' => $_POST['payment_method'] ?? 'cash_on_delivery',
                    'payment_reference' => $_POST['payment_reference'] ?? '',
                    'advance_amount_paid' => $_POST['advance_amount_paid'] ?? '',
                    'receipt_display_name' => $_POST['receipt_display_name'] ?? '',
                    'max_spending_limit' => $_POST['max_spending_limit'] ?? '',
                    'substitution_preference' => $_POST['substitution_preference'] ?? 'ask_first',
                ],
                $items
            );

            Session::setFlash('success', 'Order submitted! Your Preliminary Order Summary is ready while an available rider reviews your request.');
            $this->redirect('index.php?page=portal&action=detail&id=' . $orderId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect('index.php?page=portal&action=create');
        }
    }

    public function detail(): void
    {
        $customerId = $this->currentCustomerId();
        $orderId = (int) ($_GET['id'] ?? 0);
        $orderModel = new CustomerOrder();
        $orderModel->expireStaleOffers();
        $order = $orderModel->findFull($orderId);

        if (!$order || (int) $order['customer_id'] !== $customerId) {
            Session::setFlash('error', 'Order not found or access denied.');
            $this->redirect('index.php?page=portal');
        }

        $convModel = new OrderConversation();
        $messages = [];
        if (!empty($order['conversation'])) {
            $messages = $convModel->getMessages($orderId);
            $convModel->markRead($orderId, (int) Session::userId());
        }

        $this->render('customer_order_detail_view', [
            'pageTitle' => 'Order ' . $order['order_code'],
            'pageSubtitle' => 'Live order progress, direct rider messaging, and transaction receipts',
            'order' => $order,
            'messages' => $messages,
            'quickReplies' => OrderConversation::CUSTOMER_QUICK_REPLIES,
            'csrfToken' => Session::csrfToken(),
            'loadChat' => true,
        ]);
    }

    public function cancelOrder(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=portal&action=detail&id=' . $orderId;
        $this->requireCsrf($fallback);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order || (int) $order['customer_id'] !== $customerId) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=portal');
        }

        $preset = trim((string) ($_POST['cancellation_reason_preset'] ?? ''));
        $custom = trim((string) ($_POST['cancellation_reason'] ?? ''));
        $reasonParts = array_filter([$preset, $custom], static fn($v) => $v !== '');
        $reason = implode(' — ', $reasonParts);

        try {
            $orderModel->cancelOrder($orderId, $reason, (int) Session::userId(), 'Customer');
            Session::setFlash('success', 'Order cancelled and Cancellation Summary issued.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($fallback);
    }

    public function submitSupport(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=portal&action=detail&id=' . $orderId;
        $this->requireCsrf($fallback);

        $order = (new CustomerOrder())->find($orderId);
        if (!$order || (int) $order['customer_id'] !== $customerId) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=portal');
        }

        try {
            (new OrderConversation())->createSupportRequest(
                $orderId,
                (int) Session::userId(),
                trim((string) ($_POST['category'] ?? 'order_issue')),
                trim((string) ($_POST['subject'] ?? '')),
                trim((string) ($_POST['description'] ?? ''))
            );
            Session::setFlash('success', 'Support request submitted for Administrator review. (Closed order conversations remain archived.)');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($fallback);
    }

    public function profile(): void
    {
        $customerId = $this->currentCustomerId();
        $customer = (new Customer())->findByUserId((int) Session::userId());
        $userFull = (new User())->findWithRoleById((int) Session::userId());
        $addresses = (new CustomerAddress())->getForCustomer($customerId);
        $serviceArea = Setting::getActiveServiceArea();
        $activeTab = trim((string) ($_GET['tab'] ?? 'profile'));
        if (!in_array($activeTab, ['profile', 'addresses', 'security'], true)) {
            $activeTab = 'profile';
        }

        $this->render('customer_profile_view', [
            'pageTitle' => 'Profile & Addresses',
            'pageSubtitle' => 'Manage your personal profile, saved delivery addresses, and account security',
            'customer' => $customer,
            'userAccount' => $userFull,
            'addresses' => $addresses,
            'serviceArea' => $serviceArea,
            'activeTab' => $activeTab,
            'csrfToken' => Session::csrfToken(),
            'loadLeaflet' => true,
            'tileUrl' => Config::mapTileUrl(),
            'tileAttribution' => Config::mapTileAttribution(),
        ]);
    }

    public function updateProfile(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal&action=profile&tab=profile');
        }
        $this->requireCsrf('index.php?page=portal&action=profile&tab=profile');

        try {
            (new Customer())->updateCustomerProfile($customerId, (int) Session::userId(), $_POST);
            $newName = trim((string) ($_POST['full_name'] ?? ''));
            if ($newName !== '') {
                $_SESSION['user']['full_name'] = $newName;
            }
            if (array_key_exists('email', $_POST)) {
                $newEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
                $_SESSION['user']['email'] = $newEmail !== '' ? $newEmail : null;
            }
            Session::setFlash('success', 'Personal profile and receipt display name updated. Previously issued receipts remain preserved as historical snapshots.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=portal&action=profile&tab=profile');
    }

    public function updateSecurity(): void
    {
        $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal&action=profile&tab=security');
        }
        $this->requireCsrf('index.php?page=portal&action=profile&tab=security');

        $mode = trim((string) ($_POST['security_action'] ?? 'recovery'));
        $userId = (int) Session::userId();
        $userModel = new User();

        try {
            if ($mode === 'password') {
                $currentPw = (string) ($_POST['current_password'] ?? '');
                $newPw = (string) ($_POST['new_password'] ?? '');
                $confirmPw = (string) ($_POST['confirm_password'] ?? '');
                if ($newPw !== $confirmPw) {
                    throw new RuntimeException('New password and confirmation do not match.');
                }
                if (strlen($newPw) < 8) {
                    throw new RuntimeException('New password must be at least 8 characters.');
                }
                $uRow = $userModel->find($userId);
                if (!$uRow || !password_verify($currentPw, (string) $uRow['password_hash'])) {
                    throw new RuntimeException('Your current password is incorrect.');
                }
                $userModel->updatePassword($userId, $newPw);
                Session::setFlash('success', 'Password updated successfully.');
            } else {
                $rq = trim((string) ($_POST['recovery_question'] ?? ''));
                $ra = trim((string) ($_POST['recovery_answer'] ?? ''));
                $userModel->setSecurityRecovery($userId, $rq, $ra);
                Session::setFlash('success', 'Account recovery question updated. You can use it to recover your password even without an email address.');
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=portal&action=profile&tab=security');
    }

    public function saveAddress(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal&action=profile&tab=addresses');
        }
        $this->requireCsrf('index.php?page=portal&action=profile&tab=addresses');

        $formatted = trim((string) ($_POST['formatted_address'] ?? ''));
        if ($formatted === '') {
            Session::setFlash('error', 'Please enter a delivery address.');
            $this->redirect('index.php?page=portal&action=profile&tab=addresses');
        }

        try {
            $addr = new CustomerAddress();
            $addr->setCustomerId($customerId);
            $addr->setLabel(trim((string) ($_POST['label'] ?? 'Home')) ?: 'Home');
            $addr->setFormattedAddress($formatted);
            $addr->setStreetAddress($_POST['street_address'] ?? null);
            $addr->setBarangay($_POST['barangay'] ?? null);
            $addr->setCityMunicipality($_POST['city_municipality'] ?? null);
            $addr->setProvince($_POST['province'] ?? null);
            $addr->setLandmarksDirections($_POST['landmarks_directions'] ?? null);
            $lat = isset($_POST['latitude']) && is_numeric($_POST['latitude']) ? (float) $_POST['latitude'] : null;
            $lng = isset($_POST['longitude']) && is_numeric($_POST['longitude']) ? (float) $_POST['longitude'] : null;
            $addr->setLatitude($lat);
            $addr->setLongitude($lng);
            $addr->setLocationPrecision($lat !== null && $lng !== null ? 'manual_pin' : 'manual_text');
            $addr->setIsDefault(!empty($_POST['is_default']));
            $addr->saveProfileAddress((int) Session::userId());
            Session::setFlash('success', 'Saved address added to your address book.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=portal&action=profile&tab=addresses');
    }

    public function setDefaultAddress(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal&action=profile&tab=addresses');
        }
        $this->requireCsrf('index.php?page=portal&action=profile&tab=addresses');

        $addressId = (int) ($_POST['address_id'] ?? 0);
        try {
            (new CustomerAddress())->setDefaultProfileAddress($addressId, $customerId);
            Session::setFlash('success', 'Default delivery address updated.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=portal&action=profile&tab=addresses');
    }

    public function deleteAddress(): void
    {
        $customerId = $this->currentCustomerId();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=portal&action=profile&tab=addresses');
        }
        $this->requireCsrf('index.php?page=portal&action=profile&tab=addresses');

        $addressId = (int) ($_POST['address_id'] ?? 0);
        try {
            $model = new CustomerAddress();
            $existing = $model->find($addressId);
            if ($existing && (int) $existing['customer_id'] === $customerId) {
                $model->removeSavedAddress($addressId, $customerId);
                Session::setFlash('success', 'Saved address removed.');
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=portal&action=profile&tab=addresses');
    }

    public function markNotificationsRead(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=dashboard');
        }
        $this->requireCsrf('index.php?page=dashboard');
        (new OrderConversation())->markNotificationsRead((int) Session::userId());
        $returnTo = trim((string) ($_POST['return_to'] ?? 'index.php?page=dashboard'));
        if (!str_starts_with($returnTo, 'index.php')) {
            $returnTo = 'index.php?page=dashboard';
        }
        $this->redirect($returnTo);
    }
}
