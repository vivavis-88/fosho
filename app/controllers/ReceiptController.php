<?php

declare(strict_types=1);

class ReceiptController extends BaseController
{
    private function assertReceiptAccess(array $receipt): void
    {
        if (Session::isAdmin()) {
            return;
        }
        if (Session::isRider() && Session::riderId() !== null && (int) ($receipt['rider_id'] ?? 0) === Session::riderId()) {
            return;
        }
        if (Session::isCustomer() && Session::customerId() !== null && (int) ($receipt['customer_id'] ?? 0) === Session::customerId()) {
            return;
        }
        Session::setFlash('error', 'Access denied. You are not authorized to view this receipt.');
        $this->redirect('index.php?page=dashboard');
    }

    private function backUrlForOrder(int $orderId): string
    {
        if (Session::isCustomer()) {
            return 'index.php?page=portal&action=detail&id=' . $orderId;
        }
        if (Session::isAdmin()) {
            return 'index.php?page=orders&action=detail&id=' . $orderId;
        }
        return 'index.php?page=workspace&open=' . $orderId;
    }

    public function view(): void
    {
        $this->requireLogin();
        $receiptId = (int) ($_GET['id'] ?? 0);
        $receiptModel = new OrderReceipt();
        $receipt = $receiptModel->findDetailed($receiptId);
        if (!$receipt) {
            Session::setFlash('error', 'Receipt not found.');
            $this->redirect('index.php?page=dashboard');
        }
        $this->assertReceiptAccess($receipt);

        $allReceipts = $receiptModel->getForOrder((int) $receipt['order_id']);
        $canConfirm = empty($receipt['confirmed_at'])
            && in_array($receipt['receipt_type'], ['final', 'cancellation'], true)
            && (Session::isCustomer() || Session::isAdmin());

        $this->render('receipt_view', [
            'pageTitle' => ($receipt['snapshot']['document_title'] ?? 'Transaction Receipt') . ' — ' . $receipt['receipt_number'],
            'hideShell' => true,
            'receipt' => $receipt,
            'allReceipts' => $allReceipts,
            'canConfirm' => $canConfirm,
            'backUrl' => $this->backUrlForOrder((int) $receipt['order_id']),
            'csrfToken' => Session::csrfToken(),
        ]);
    }

    public function pdf(): void
    {
        $this->requireLogin();
        $receiptId = (int) ($_GET['id'] ?? 0);
        $receipt = (new OrderReceipt())->findDetailed($receiptId);
        if (!$receipt) {
            Session::setFlash('error', 'Receipt not found.');
            $this->redirect('index.php?page=dashboard');
        }
        $this->assertReceiptAccess($receipt);

        $pdfBytes = ReceiptPdfGenerator::generate($receipt);
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $receipt['receipt_number']) . '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdfBytes;
        exit;
    }

    public function issueFinal(): void
    {
        $this->requireLogin();
        if (!$this->isPost() || Session::isCustomer()) {
            $this->redirect('index.php?page=dashboard');
        }

        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = $this->backUrlForOrder($orderId);
        $this->requireCsrf($fallback);

        $order = (new CustomerOrder())->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect($fallback);
        }
        if (Session::isRider() && (int) ($order['rider_id'] ?? 0) !== Session::riderId()) {
            Session::setFlash('error', 'Access denied.');
            $this->redirect('index.php?page=workspace');
        }

        try {
            $receiptId = (new OrderReceipt())->issueFinal(
                $orderId,
                (int) Session::userId(),
                [
                    'payment_method' => $_POST['payment_method'] ?? ($order['payment_method'] ?? 'cash_on_delivery'),
                    'cash_received' => $_POST['cash_received'] ?? '',
                    'amount_paid' => $_POST['amount_paid'] ?? '',
                    'payment_reference' => $_POST['payment_reference'] ?? '',
                    'payment_status' => $_POST['payment_status'] ?? '',
                    'payment_notes' => $_POST['payment_notes'] ?? '',
                ],
                is_numeric($_POST['discount_amount'] ?? '') ? (float) $_POST['discount_amount'] : 0.0,
                trim((string) ($_POST['correction_reason'] ?? ''))
            );
            Session::setFlash('success', 'Final Transaction Receipt issued! The customer can now review and confirm it to close the order conversation.');
            $this->redirect('index.php?page=receipts&action=view&id=' . $receiptId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect($fallback);
        }
    }

    public function reissue(): void
    {
        // Versioned receipt correction delegates cleanly to issueFinal with mandatory correction_reason
        $this->issueFinal();
    }

    public function confirm(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=dashboard');
        }

        $receiptId = (int) ($_POST['receipt_id'] ?? 0);
        $fallback = 'index.php?page=receipts&action=view&id=' . $receiptId;
        $this->requireCsrf($fallback);

        $receiptModel = new OrderReceipt();
        $receipt = $receiptModel->findDetailed($receiptId);
        if (!$receipt) {
            Session::setFlash('error', 'Receipt not found.');
            $this->redirect('index.php?page=dashboard');
        }
        $this->assertReceiptAccess($receipt);

        if (Session::isRider()) {
            Session::setFlash('error', 'Only the customer or an administrator can confirm the final transaction receipt.');
            $this->redirect($fallback);
        }

        try {
            $confirmed = $receiptModel->confirmReceipt($receiptId, (int) Session::userId(), Session::role());
            $closedReason = $confirmed['receipt_type'] === 'cancellation'
                ? OrderConversation::CANCELLED_CLOSED_NOTICE
                : OrderConversation::CLOSED_NOTICE;
            MessageController::pushToOptionalWsRelay((int) $receipt['order_id'], 'conversation_closed', [
                'status' => 'Closed',
                'closed_reason' => $closedReason,
            ]);
            $msg = $confirmed['receipt_type'] === 'cancellation'
                ? 'Cancellation Summary confirmed. The order conversation has been closed and archived.'
                : 'Final Receipt confirmed! Thank you — the order conversation is now closed and archived as read-only.';
            Session::setFlash('success', $msg);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $returnTo = trim((string) ($_POST['return_to'] ?? ''));
        if ($returnTo !== '' && str_starts_with($returnTo, 'index.php')) {
            $this->redirect($returnTo);
        }
        $this->redirect($fallback);
    }
}
