<?php

declare(strict_types=1);

class OrderAdminController extends BaseController
{
    public function index(): void
    {
        $this->requireAdmin();

        $filters = [
            'status' => trim((string) ($_GET['status'] ?? '')),
            'assignment_status' => trim((string) ($_GET['assignment_status'] ?? '')),
            'order_origin' => trim((string) ($_GET['order_origin'] ?? '')),
            'rider_id' => $_GET['rider_id'] ?? '',
            'customer_id' => $_GET['customer_id'] ?? '',
            'date_from' => $_GET['date_from'] ?? '',
            'date_to' => $_GET['date_to'] ?? '',
            'q' => trim((string) ($_GET['q'] ?? '')),
        ];

        $orderModel = new CustomerOrder();
        $orderModel->expireStaleOffers();
        $orders = $orderModel->getFiltered($filters);
        $stats = $orderModel->getWorkspaceStats(null);

        $this->render('admin_orders_view', [
            'pageTitle' => 'Customer Orders',
            'pageSubtitle' => 'Operational oversight of rider notebooks, shopping stops, expenses, and deliveries',
            'orders' => $orders,
            'stats' => $stats,
            'filters' => $filters,
            'statuses' => CustomerOrder::STATUSES,
            'riders' => (new Rider())->getAllWithUsers(),
            'customers' => (new Customer())->getAllWithCounts(),
            'csrfToken' => Session::csrfToken(),
        ]);
    }

    public function detail(): void
    {
        $this->requireAdmin();

        $orderId = (int) ($_GET['id'] ?? 0);
        $order = (new CustomerOrder())->findFull($orderId);
        if (!$order) {
            Session::setFlash('error', 'Customer order not found.');
            $this->redirect('index.php?page=orders');
        }

        $messages = [];
        if (!empty($order['conversation'])) {
            $messages = (new OrderConversation())->getMessages($orderId);
        }

        $this->render('admin_order_detail_view', [
            'pageTitle' => 'Order ' . $order['order_code'],
            'pageSubtitle' => 'Original request, organized items, receipts, payments, conversation audit & support',
            'order' => $order,
            'messages' => $messages,
            'riders' => (new Rider())->getActiveRiders(),
            'orderStatuses' => CustomerOrder::STATUSES,
            'noteTypes' => CustomerOrder::NOTE_TYPES,
            'expenseTypes' => CustomerOrder::EXPENSE_TYPES,
            'expensePolicies' => CustomerOrder::EXPENSE_POLICIES,
            'paymentStatuses' => OrderReceipt::PAYMENT_STATUSES,
            'precisionLabels' => CustomerAddress::PRECISION_LABELS,
            'privacyLabels' => CustomerAddress::PRIVACY_STATUS_LABELS,
            'retentionPolicy' => (new Setting())->getAddressRetentionPolicy(),
            'csrfToken' => Session::csrfToken(),
        ]);
    }

    public function redactAddress(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=orders');
        }

        $orderId = (int) ($_POST['order_id'] ?? 0);
        $mode = trim((string) ($_POST['privacy_mode'] ?? 'anonymized'));
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $fallback = $orderId > 0 ? 'index.php?page=orders&action=detail&id=' . $orderId : 'index.php?page=orders';
        $this->requireCsrf($fallback);

        try {
            $changed = (new CustomerAddress())->redactOrderAddress($orderId, $mode, (int) Session::userId(), $reason);
            if ($changed) {
                $label = $mode === 'deleted' ? 'deleted' : 'anonymized';
                Session::setFlash('success', "Precise delivery address {$label}. Financial totals, rider earnings, and delivery audit records remain intact.");
            } else {
                Session::setFlash('success', 'Address already matches the selected privacy state.');
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($fallback);
    }

    public function reviewExpense(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=orders');
        }

        $expenseId = (int) ($_POST['expense_id'] ?? 0);
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = $orderId > 0 ? 'index.php?page=orders&action=detail&id=' . $orderId : 'index.php?page=orders';
        $this->requireCsrf($fallback);

        try {
            $resolvedOrderId = (new CustomerOrder())->reviewExpense(
                $expenseId,
                trim((string) ($_POST['policy_status'] ?? 'Pending Review')),
                trim((string) ($_POST['admin_note'] ?? '')),
                (int) Session::userId()
            );
            Session::setFlash('success', 'Expense policy decision saved.');
            $this->redirect('index.php?page=orders&action=detail&id=' . $resolvedOrderId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect($fallback);
        }
    }

    public function updateAssignment(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=orders');
        }

        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=orders&action=detail&id=' . $orderId;
        $this->requireCsrf($fallback);

        $riderId = (int) ($_POST['rider_id'] ?? 0);
        $remit = is_numeric($_POST['hub_remittance_amount'] ?? '') ? (float) $_POST['hub_remittance_amount'] : 0.0;

        try {
            (new CustomerOrder())->assignRider($orderId, $riderId > 0 ? $riderId : null, $remit, (int) Session::userId());
            Session::setFlash('success', 'Order rider assignment and hub remittance updated.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect($fallback);
    }

    public function recordPayment(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=orders');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=orders&action=detail&id=' . $orderId;
        $this->requireCsrf($fallback);

        try {
            (new OrderReceipt())->recordPayment($orderId, [
                'payment_method' => $_POST['payment_method'] ?? 'cash_on_delivery',
                'payment_status' => $_POST['payment_status'] ?? 'Verified',
                'amount_due' => is_numeric($_POST['amount_due'] ?? '') ? (float) $_POST['amount_due'] : 0.0,
                'amount_paid' => is_numeric($_POST['amount_paid'] ?? '') ? (float) $_POST['amount_paid'] : 0.0,
                'cash_received' => $_POST['cash_received'] ?? null,
                'refund_amount' => is_numeric($_POST['refund_amount'] ?? '') ? (float) $_POST['refund_amount'] : 0.0,
                'payment_reference' => $_POST['payment_reference'] ?? '',
                'notes' => $_POST['notes'] ?? '',
            ], (int) Session::userId());
            Session::setFlash('success', 'Payment audit record saved.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($fallback);
    }

    public function reviewSupport(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=orders');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $supportId = (int) ($_POST['support_id'] ?? 0);
        $fallback = 'index.php?page=orders&action=detail&id=' . $orderId;
        $this->requireCsrf($fallback);

        try {
            (new OrderConversation())->reviewSupportRequest(
                $supportId,
                trim((string) ($_POST['status'] ?? 'Under Review')),
                trim((string) ($_POST['admin_response'] ?? '')),
                (int) Session::userId()
            );
            Session::setFlash('success', 'Support request updated.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($fallback);
    }

    /**
     * Controlled Administrator-only order creation on behalf of a customer when operationally necessary.
     * Riders can NEVER access this action.
     */
    public function storeOnBehalf(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=orders');
        }
        $this->requireCsrf('index.php?page=orders');

        $customerId = (int) ($_POST['customer_id'] ?? 0);
        $customerName = trim((string) ($_POST['customer_name'] ?? ''));
        $customerContact = trim((string) ($_POST['customer_contact'] ?? ''));
        $originalNote = trim((string) ($_POST['original_note'] ?? ''));
        $deliveryAddress = trim((string) ($_POST['delivery_address'] ?? ''));
        $riderId = (int) ($_POST['rider_id'] ?? 0);

        if ($originalNote === '' || $deliveryAddress === '') {
            Session::setFlash('error', 'Order request note and delivery address are required.');
            $this->redirect('index.php?page=orders');
        }

        try {
            if ($customerId <= 0) {
                $customerId = (new Customer())->findOrCreateForOrder($customerName, $customerContact);
            }
            $parsed = OrderNoteParser::parse($originalNote);
            $orderModel = new CustomerOrder();
            $orderId = $orderModel->createOrder([
                'customer_id' => $customerId,
                'original_note' => $originalNote,
                'additional_instructions' => trim((string) ($_POST['additional_instructions'] ?? '')),
                'delivery_address' => $deliveryAddress,
            ], $parsed['items'] ?? [], (int) Session::userId(), $riderId > 0 ? $riderId : null);

            $orderModel->markAdminOrigin($orderId, $riderId > 0 ? 'accepted' : 'open_pool');

            (new OrderReceipt())->issuePreliminary($orderId, (int) Session::userId());
            if ($riderId > 0) {
                (new OrderConversation())->openForOrder($orderId, $customerId, $riderId, (int) Session::userId());
            }

            Session::setFlash('success', 'Admin-created order recorded on behalf of customer with Preliminary Order Summary.');
            $this->redirect('index.php?page=orders&action=detail&id=' . $orderId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect('index.php?page=orders');
        }
    }
}
