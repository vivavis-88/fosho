<?php

declare(strict_types=1);

class WorkspaceController extends BaseController
{
    private function assertOrderAccess(array $order): void
    {
        if (Session::isAdmin()) {
            return;
        }
        $riderId = Session::riderId();
        if (!$riderId || (int) ($order['rider_id'] ?? 0) !== $riderId) {
            Session::setFlash('error', 'Access denied. You can only view and manage orders assigned to your rider workspace.');
            $this->redirect('index.php?page=workspace');
        }
    }

    public function index(): void
    {
        $this->requireLogin();
        if (Session::isAdmin() && empty($_GET['preview'])) {
            $this->redirect('index.php?page=orders');
        }
        $this->requireRider();

        $riderId = (int) Session::riderId();
        $filters = [
            'status' => trim((string) ($_GET['status'] ?? '')),
            'q' => trim((string) ($_GET['q'] ?? '')),
            'inbox' => trim((string) ($_GET['inbox'] ?? 'all')),
        ];
        if (!in_array($filters['inbox'], ['all', 'unread', 'active', 'archived'], true)) {
            $filters['inbox'] = 'all';
        }

        $orderModel = new CustomerOrder();
        $orders = $orderModel->getFilteredHydrated($filters, $riderId, 30);
        $incomingRequests = $orderModel->getIncomingForRider($riderId);
        $stats = $orderModel->getWorkspaceStats($riderId);
        $serviceArea = Setting::getActiveServiceArea();
        $riderAvailability = (new Rider())->getAvailability($riderId);
        $convModel = new OrderConversation();
        $notifications = $convModel->getUnreadNotifications((int) Session::userId(), 8);
        $establishments = (new Establishment())->search(['service_area' => $serviceArea]);
        $customers = (new Customer())->getActiveCustomers();
        $openOrderId = (int) ($_GET['open'] ?? $_GET['order_id'] ?? 0);

        $inboxItems = $convModel->getInboxForUser((int) Session::userId(), 'Rider', null, $riderId, $filters['inbox']);
        $inboxCounts = [
            'all' => count($convModel->getInboxForUser((int) Session::userId(), 'Rider', null, $riderId, 'all')),
            'unread' => count($convModel->getInboxForUser((int) Session::userId(), 'Rider', null, $riderId, 'unread')),
            'active' => count($convModel->getInboxForUser((int) Session::userId(), 'Rider', null, $riderId, 'active')),
            'archived' => count($convModel->getInboxForUser((int) Session::userId(), 'Rider', null, $riderId, 'archived')),
        ];

        // Select active order for the Side-by-Side Order + Conversation view
        $activeOrder = null;
        foreach ($orders as &$ordRow) {
            $ordId = (int) $ordRow['order_id'];
            if (!empty($ordRow['conversation'])) {
                $ordRow['unread_messages'] = $convModel->countUnreadForOrder($ordId, (int) Session::userId());
            } else {
                $ordRow['unread_messages'] = 0;
            }
            if ($openOrderId > 0 && $ordId === $openOrderId) {
                $activeOrder = &$ordRow;
            }
        }
        unset($ordRow);

        if ($activeOrder === null && $openOrderId > 0) {
            $direct = $orderModel->findFull($openOrderId);
            if ($direct && (int) ($direct['rider_id'] ?? 0) === $riderId) {
                $activeOrder = $direct;
            }
        }

        if ($activeOrder !== null) {
            $openOrderId = (int) $activeOrder['order_id'];
            if (!empty($activeOrder['conversation'])) {
                $convModel->markRead($openOrderId, (int) Session::userId());
                $activeOrder['messages'] = $convModel->getMessages($openOrderId);
                $activeOrder['unread_messages'] = 0;
            } else {
                $activeOrder['messages'] = [];
                $activeOrder['unread_messages'] = 0;
            }
        }

        $this->render('workspace_view', [
            'pageTitle' => 'Rider Workspace',
            'pageSubtitle' => 'Incoming requests, order inbox & fulfillment in ' . $serviceArea['city'] . ', ' . $serviceArea['province'],
            'orders' => $orders,
            'activeOrder' => $activeOrder,
            'inboxItems' => $inboxItems,
            'inboxCounts' => $inboxCounts,
            'incomingRequests' => $incomingRequests,
            'riderAvailability' => $riderAvailability,
            'notifications' => $notifications,
            'quickReplies' => OrderConversation::RIDER_QUICK_REPLIES,
            'taxConfig' => (new Setting())->getTaxConfig(),
            'stats' => $stats,
            'filters' => $filters,
            'establishments' => $establishments,
            'customers' => $customers,
            'serviceArea' => $serviceArea,
            'openOrderId' => $openOrderId,
            'orderStatuses' => CustomerOrder::STATUSES,
            'noteTypes' => CustomerOrder::NOTE_TYPES,
            'expenseTypes' => CustomerOrder::EXPENSE_TYPES,
            'categories' => Establishment::CATEGORIES,
            'precisionLabels' => CustomerAddress::PRECISION_LABELS,
            'privacyLabels' => CustomerAddress::PRIVACY_STATUS_LABELS,
            'csrfToken' => Session::csrfToken(),
            'defaultLat' => (float) $serviceArea['center_lat'],
            'defaultLng' => (float) $serviceArea['center_lng'],
            'tileUrl' => Config::mapTileUrl(),
            'tileAttribution' => Config::mapTileAttribution(),
            'loadLeaflet' => true,
            'loadChat' => true,
        ]);
    }

    public function customerAddressesJson(): void
    {
        $this->requireLogin();
        $customerId = (int) ($_GET['customer_id'] ?? 0);
        if ($customerId <= 0) {
            $this->jsonResponse(['ok' => true, 'addresses' => []]);
        }
        $addresses = (new CustomerAddress())->getForCustomer($customerId);
        $this->jsonResponse(['ok' => true, 'addresses' => $addresses]);
    }

    public function updateDestination(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->updateDestination($orderId, $_POST, (int) Session::userId());
            Session::setFlash('success', 'Order delivery destination updated (customer permanent profile unchanged).');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function parseNote(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
        }
        $this->requireJsonCsrf();

        $payload = json_decode((string) file_get_contents('php://input'), true);
        $note = trim((string) ($payload['note'] ?? $_POST['note'] ?? ''));

        $parsed = OrderNoteParser::parse($note);
        $this->jsonResponse([
            'ok' => true,
            'parsed' => $parsed,
        ]);
    }

    public function createOrder(): void
    {
        $this->requireRider();
        Session::setFlash('error', 'Orders are submitted by customers through the Customer Portal and appear automatically in your workspace once accepted.');
        $this->redirect('index.php?page=workspace');
    }

    public function addItem(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->addItem($orderId, [
                'item_name' => $_POST['item_name'] ?? '',
                'quantity' => $_POST['quantity'] ?? null,
                'unit' => $_POST['unit'] ?? '',
                'specifications' => $_POST['specifications'] ?? '',
                'suggested_category' => $_POST['suggested_category'] ?? '',
                'stop_id' => $_POST['stop_id'] ?? null,
                'establishment_id' => $_POST['establishment_id'] ?? null,
                'item_source' => !empty($_POST['is_custom_task']) ? 'custom_errand' : 'manual_entry',
                'is_custom_task' => !empty($_POST['is_custom_task']),
            ], (int) Session::userId());
            Session::setFlash('success', 'Item added to order.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function updateItem(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->updateItem($orderId, $itemId, $_POST, (int) Session::userId());
            Session::setFlash('success', 'Order item updated.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function attachStop(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        $estId = (int) ($_POST['establishment_id'] ?? 0);
        $customName = trim((string) ($_POST['custom_store_name'] ?? ''));
        $customAddress = trim((string) ($_POST['custom_store_address'] ?? ''));
        $itemIds = isset($_POST['item_ids']) && is_array($_POST['item_ids']) ? $_POST['item_ids'] : [];

        try {
            $orderModel->attachStop(
                $orderId,
                $estId > 0 ? $estId : null,
                $customName,
                $customAddress,
                $itemIds,
                (int) Session::userId(),
                true
            );
            Session::setFlash('success', 'Store stop linked to order.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function recordArrival(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $stopId = (int) ($_POST['stop_id'] ?? 0);
        $method = trim((string) ($_POST['arrival_method'] ?? 'manual'));
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->recordStopArrival($orderId, $stopId, $method, (int) Session::userId());
            Session::setFlash('success', 'Store arrival recorded. Remember to confirm items once collected.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function confirmStop(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $stopId = (int) ($_POST['stop_id'] ?? 0);
        $outcome = trim((string) ($_POST['outcome'] ?? 'Collected'));
        $amountRaw = trim((string) ($_POST['purchase_amount'] ?? ''));
        $receiptRef = trim((string) ($_POST['receipt_ref'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        $purchaseAmount = ($amountRaw !== '' && is_numeric($amountRaw)) ? max(0, (float) $amountRaw) : null;

        try {
            $orderModel->confirmStopCollection($orderId, $stopId, $outcome, $purchaseAmount, $receiptRef, $note, (int) Session::userId());
            Session::setFlash('success', "Shopping stop marked as {$outcome}.");
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function addNote(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->addNote(
                $orderId,
                (int) Session::userId(),
                trim((string) ($_POST['note_type'] ?? 'general')),
                trim((string) ($_POST['body'] ?? ''))
            );
            Session::setFlash('success', 'Order update note recorded.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function addExpense(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        $stopId = (int) ($_POST['stop_id'] ?? 0);
        $expenseType = trim((string) ($_POST['expense_type'] ?? 'purchased_products'));
        $description = trim((string) ($_POST['description'] ?? ''));
        $amountRaw = trim((string) ($_POST['amount'] ?? ''));
        $receiptRef = trim((string) ($_POST['receipt_ref'] ?? ''));

        if ($amountRaw === '' || !is_numeric($amountRaw) || (float) $amountRaw < 0) {
            Session::setFlash('error', 'Enter a valid non-negative expense amount.');
            $this->redirect($returnUrl);
        }

        try {
            $orderModel->recordExpense(
                $orderId,
                $stopId > 0 ? $stopId : null,
                $expenseType,
                $description,
                (float) $amountRaw,
                $receiptRef,
                (int) Session::userId()
            );
            Session::setFlash('success', 'Expense recorded (kept separate from rider delivery earnings).');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function startDelivery(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $deliveryId = $orderModel->startDeliveryAndLink(
                $orderId,
                (int) Session::userId(),
                Session::role(),
                Session::riderId()
            );
            Session::setFlash('success', "Order is now Out for Delivery (linked to Delivery #{$deliveryId}).");
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function confirmHandoff(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->confirmHandoff(
                $orderId,
                trim((string) ($_POST['handoff_method'] ?? 'otp_code')),
                trim((string) ($_POST['handoff_code'] ?? '')),
                trim((string) ($_POST['handoff_note'] ?? '')),
                (int) Session::userId(),
                Session::role(),
                Session::riderId()
            );
            Session::setFlash('success', 'Customer handoff confirmed and order marked Delivered.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function updateStatus(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->updateOrderStatus(
                $orderId,
                trim((string) ($_POST['status'] ?? '')),
                trim((string) ($_POST['reason'] ?? '')),
                (int) Session::userId()
            );
            Session::setFlash('success', 'Order status updated.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function setAvailability(): void
    {
        $this->requireRider();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $returnTo = trim((string) ($_POST['return_to'] ?? 'index.php?page=workspace'));
        if (!str_starts_with($returnTo, 'index.php')) {
            $returnTo = 'index.php?page=workspace';
        }
        $this->requireCsrf($returnTo);

        $status = trim((string) ($_POST['availability_status'] ?? 'Unavailable'));
        $area = trim((string) ($_POST['service_area_label'] ?? ''));

        try {
            (new Rider())->setAvailability((int) Session::riderId(), $status, $area !== '' ? $area : null);
            $msg = match ($status) {
                'Available' => 'Availability set to Available. Customers can now select you for new orders.',
                'Busy' => 'Availability set to Busy. You will not appear as open for new customer requests.',
                default => 'Availability set to Unavailable.',
            };
            Session::setFlash('success', $msg);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnTo);
    }

    public function acceptRequest(): void
    {
        $this->requireRider();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $this->requireCsrf('index.php?page=workspace');

        $orderId = (int) ($_POST['order_id'] ?? 0);
        try {
            (new CustomerOrder())->acceptOrderRequest($orderId, (int) Session::riderId(), (int) Session::userId());
            Session::setFlash('success', 'Order accepted! All customer details, items, and live order messaging have been loaded into your workspace.');
            $this->redirect('index.php?page=workspace&open=' . $orderId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect('index.php?page=workspace');
        }
    }

    public function declineRequest(): void
    {
        $this->requireRider();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $this->requireCsrf('index.php?page=workspace');

        $orderId = (int) ($_POST['order_id'] ?? 0);
        $reason = trim((string) ($_POST['decline_reason'] ?? ''));
        try {
            (new CustomerOrder())->declineOrderRequest($orderId, (int) Session::riderId(), (int) Session::userId(), $reason);
            Session::setFlash('success', 'Order request declined and released to other available riders.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect('index.php?page=workspace');
    }

    public function recordCustomerArrival(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $orderModel->recordCustomerArrival($orderId, (int) Session::userId());
            Session::setFlash('success', 'Arrival at customer location recorded. Confirm customer handoff once items are delivered.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($returnUrl);
    }

    /**
     * SINGLE ONE-WAY RIDER DELIVERY COMPLETION:
     * Marks order Delivered, advances linked delivery, and immediately generates the immutable Final Receipt.
     */
    public function markDelivered(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        try {
            $res = $orderModel->markDeliveredAndIssueReceipt(
                $orderId,
                (int) Session::userId(),
                Session::role(),
                Session::riderId(),
                [
                    'handoff_code' => trim((string) ($_POST['handoff_code'] ?? '')),
                    'handoff_note' => trim((string) ($_POST['handoff_note'] ?? '')),
                    'payment_method' => trim((string) ($_POST['payment_method'] ?? ($order['payment_method'] ?? 'cash_on_delivery'))),
                    'cash_received' => $_POST['cash_received'] ?? '',
                    'amount_paid' => $_POST['amount_paid'] ?? '',
                    'payment_reference' => trim((string) ($_POST['payment_reference'] ?? '')),
                    'discount_amount' => $_POST['discount_amount'] ?? '0',
                ]
            );
            Session::setFlash('success', "Order marked Delivered and Final Receipt {$res['receipt_number']} sent to the customer. Awaiting customer's CONFIRM RECEIVED & RECEIPT.");
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    /**
     * Save inline actual prices & collected toggles for all items on an order in one simple action.
     */
    public function quickSaveItems(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->findFull($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        $prices = is_array($_POST['item_price'] ?? null) ? $_POST['item_price'] : [];
        $statuses = is_array($_POST['item_status'] ?? null) ? $_POST['item_status'] : [];
        $notes = is_array($_POST['item_note'] ?? null) ? $_POST['item_note'] : [];

        try {
            $updated = 0;
            foreach ($order['items'] ?? [] as $it) {
                $iid = (int) $it['item_id'];
                if (!array_key_exists($iid, $prices) && !array_key_exists($iid, $statuses)) {
                    continue;
                }
                $newPrice = isset($prices[$iid]) && trim((string) $prices[$iid]) !== '' ? trim((string) $prices[$iid]) : '';
                $newStatus = isset($statuses[$iid]) ? trim((string) $statuses[$iid]) : (string) $it['status'];
                $newNote = isset($notes[$iid]) ? trim((string) $notes[$iid]) : (string) ($it['substitute_note'] ?? '');

                $orderModel->updateItem($orderId, $iid, [
                    'item_name' => $it['item_name'],
                    'quantity' => $it['quantity'],
                    'unit' => $it['unit'],
                    'specifications' => $it['specifications'],
                    'suggested_category' => $it['suggested_category'],
                    'stop_id' => $it['stop_id'],
                    'status' => $newStatus,
                    'actual_price' => $newPrice,
                    'substitute_note' => $newNote,
                ], (int) Session::userId());
                $updated++;
            }
            Session::setFlash('success', $updated > 0 ? 'Item prices and statuses saved.' : 'No item changes to save.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function cancelOrder(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=workspace');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $returnUrl = $this->returnUrl($orderId);
        $this->requireCsrf($returnUrl);

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect('index.php?page=workspace');
        }
        $this->assertOrderAccess($order);

        $preset = trim((string) ($_POST['cancellation_reason_preset'] ?? ''));
        $custom = trim((string) ($_POST['cancellation_reason'] ?? ''));
        $reasonParts = array_filter([$preset, $custom], static fn($v) => $v !== '');
        $combinedReason = implode(' — ', $reasonParts);

        try {
            $summary = $orderModel->cancelOrder(
                $orderId,
                $combinedReason,
                (int) Session::userId(),
                Session::role(),
                is_numeric($_POST['cancellation_charges'] ?? '') ? (float) $_POST['cancellation_charges'] : 0.0,
                is_numeric($_POST['refund_amount'] ?? '') ? (float) $_POST['refund_amount'] : 0.0
            );
            Session::setFlash('success', 'Order cancelled and Cancellation Summary (' . ($summary['receipt_number'] ?? 'CNL') . ') issued.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($returnUrl);
    }

    private function returnUrl(int $orderId): string
    {
        if (Session::isAdmin() && !empty($_POST['return_admin'])) {
            return 'index.php?page=orders&action=detail&id=' . $orderId;
        }
        return 'index.php?page=workspace&open=' . $orderId;
    }
}
