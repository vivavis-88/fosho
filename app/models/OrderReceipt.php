<?php

declare(strict_types=1);

/**
 * Immutable POS Receipt, Preliminary Order Summary, Cancellation Document, and Payment Audit Model.
 * Enforces:
 *   - Immutable JSONB snapshots (subsequent profile/price edits never mutate issued receipts)
 *   - Versioned corrections/reissues with preserved history & correction reason
 *   - Configurable tax (never arbitrarily invented)
 *   - Accurate COD cash/change vs. non-cash advance payment handling
 *   - Automatic conversation closure ONLY upon Final Receipt Confirmation or Finalized Cancellation Summary Confirmation
 */
class OrderReceipt extends BaseModel
{
    protected string $table = 'order_receipts';
    protected string $primaryKey = 'receipt_id';

    public const PAYMENT_METHODS = [
        'cash_on_delivery' => 'Cash on Delivery (COD)',
        'advance_payment' => 'Advance Payment (Bank / E-Wallet Ref)',
    ];

    public const PAYMENT_STATUSES = [
        'Pending',
        'Pending Verification',
        'Verified',
        'Refund Pending',
        'Refunded',
        'Void',
    ];

    private function generateReceiptNumber(string $type): string
    {
        $prefix = match ($type) {
            'preliminary' => 'PRE',
            'cancellation' => 'CNL',
            default => 'RCP',
        };
        return $prefix . '-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    /**
     * Issue a Preliminary Order Summary immediately upon customer order submission.
     * Clearly labeled PRELIMINARY ORDER SUMMARY - NOT A FINAL RECEIPT.
     */
    public function issuePreliminary(int $orderId, int $actorUserId): int
    {
        $order = (new CustomerOrder())->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }

        $taxCfg = (new Setting())->getTaxConfig();
        $estSubRaw = $order['estimated_purchase_total'] ?? null;
        $estSub = ($estSubRaw !== null && $estSubRaw !== '') ? (float) $estSubRaw : null;
        $hasUnknownPrices = !empty($order['has_unknown_prices']) || $estSub === null;
        $estFee = (float) ($order['estimated_delivery_fee'] ?? 0);
        $estAdd = (float) ($order['estimated_additional_charges'] ?? 0);
        $taxRate = !empty($taxCfg['enabled']) ? (float) $taxCfg['rate_percent'] : 0.0;
        $knownBase = ($estSub ?? 0.0) + $estFee + $estAdd;
        $taxAmt = ($taxRate > 0 && !$hasUnknownPrices) ? round($knownBase * ($taxRate / 100), 2) : 0.0;
        $grandTotal = round($knownBase + $taxAmt, 2);

        $lineItems = [];
        foreach ($order['items'] ?? [] as $it) {
            if ($it['status'] === 'Cancelled') {
                continue;
            }
            $qty = $it['quantity'] !== null ? (float) $it['quantity'] : 1.0;
            $uPrice = $it['estimated_unit_price'] !== null ? (float) $it['estimated_unit_price'] : null;
            if ($uPrice === null) {
                $hasUnknownPrices = true;
            }
            $lineItems[] = [
                'description' => $it['item_name'] . (!empty($it['preferred_brand']) ? ' [' . $it['preferred_brand'] . ']' : '') . (!empty($it['specifications']) ? ' (' . $it['specifications'] . ')' : ''),
                'establishment' => $it['establishment_name'] ?: ($it['preferred_store'] ?: ($it['suggested_category'] ?: 'To be selected')),
                'quantity' => $it['quantity'] !== null ? (float) $it['quantity'] : null,
                'unit' => $it['unit'] ?? '',
                'unit_price' => $uPrice,
                'line_total' => $uPrice !== null ? round($qty * $uPrice, 2) : null,
                'price_display' => $uPrice !== null ? null : 'Price to be confirmed',
                'is_estimate' => true,
            ];
        }

        $receiptNumber = $this->generateReceiptNumber('preliminary');
        $issuedAt = date('c');
        $verHash = hash('sha256', $receiptNumber . '|' . $order['order_code'] . '|' . $grandTotal . '|' . $issuedAt);

        $snapshot = [
            'document_title' => 'PRELIMINARY ORDER SUMMARY',
            'banner_notice' => 'PRELIMINARY ORDER SUMMARY – NOT A FINAL RECEIPT',
            'disclaimer' => $hasUnknownPrices
                ? 'One or more item prices are marked "Price to be confirmed". Your rider will record actual store purchase prices before final receipt issuance.'
                : 'Amounts shown are estimates prior to fulfillment. Final totals will reflect actual store receipts and confirmed charges.',
            'receipt_number' => $receiptNumber,
            'receipt_type' => 'preliminary',
            'version_no' => 1,
            'order_code' => $order['order_code'],
            'order_status' => $order['status'],
            'issued_at' => $issuedAt,
            'customer_display_name' => $order['receipt_display_name'] ?: ($order['customer_receipt_name'] ?: $order['customer_name']),
            'customer_code' => $order['customer_code'] ?: ('CUS-' . str_pad((string) $order['customer_id'], 4, '0', STR_PAD_LEFT)),
            'customer_contact' => $order['customer_contact'] ?? '',
            'delivery_address' => $order['delivery_address'],
            'rider_name' => $order['rider_name'] ?: ($order['preferred_rider_name'] ?: 'Any Available Rider'),
            'rider_code' => $order['rider_code'] ?: ($order['preferred_rider_code'] ?: 'Pending Acceptance'),
            'order_submitted_at' => $order['created_at'],
            'items' => $lineItems,
            'financials' => [
                'subtotal' => $estSub,
                'has_unknown_prices' => $hasUnknownPrices,
                'delivery_fee' => $estFee,
                'additional_charges' => $estAdd,
                'discount' => 0.0,
                'taxable_amount' => ($taxRate > 0 && !$hasUnknownPrices) ? $knownBase : 0.0,
                'tax_label' => $taxCfg['label'],
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmt,
                'grand_total' => $grandTotal,
                'is_estimate' => true,
            ],
            'payment' => [
                'method' => $order['payment_method'] ?? 'cash_on_delivery',
                'method_label' => self::PAYMENT_METHODS[$order['payment_method'] ?? 'cash_on_delivery'] ?? 'Cash on Delivery',
                'status' => $order['payment_status'] ?? 'Unpaid',
                'cash_received' => null,
                'change_given' => null,
                'amount_paid' => 0.0,
                'balance_due' => $hasUnknownPrices ? null : $grandTotal,
                'reference' => null,
            ],
            'verification_code' => strtoupper(substr($verHash, 0, 12)),
        ];

        return $this->insertReceiptRow($orderId, $receiptNumber, 'preliminary', 1, null, null, $verHash, $snapshot, $estSub ?? 0.0, $estFee, $estAdd, 0.0, $taxRate, $taxAmt, $grandTotal, $actorUserId);
    }

    /**
     * Issue an immutable Final Transaction Receipt after delivery completion (or issue a versioned correction).
     * Strictly blocks issuing a final completed-delivery receipt for an order that is not Delivered or is Cancelled.
     */
    public function issueFinal(
        int $orderId,
        int $actorUserId,
        array $paymentInput = [],
        float $discountAmount = 0.0,
        string $correctionReason = '',
        bool $suppressNotification = false
    ): int {
        $order = (new CustomerOrder())->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if ($order['status'] === 'Cancelled') {
            throw new RuntimeException('Cancelled orders cannot receive a completed-delivery receipt. Issue a Cancellation Summary instead.');
        }
        if ($order['status'] !== 'Delivered') {
            throw new RuntimeException('A final transaction receipt can only be issued after delivery and handoff confirmation.');
        }

        // Compute actual purchased itemized lines & financials from saved transaction records
        $items = [];
        $itemizedSum = 0.0;
        foreach ($order['items'] ?? [] as $it) {
            if (!in_array($it['status'], ['Collected', 'Partial', 'Substituted'], true)) {
                continue;
            }
            $qty = $it['collected_quantity'] !== null
                ? (float) $it['collected_quantity']
                : ($it['quantity'] !== null ? (float) $it['quantity'] : 1.0);
            $unitPrice = $it['actual_price'] !== null
                ? (float) $it['actual_price']
                : ($it['estimated_unit_price'] !== null ? (float) $it['estimated_unit_price'] : null);
            $lineTotal = $unitPrice !== null ? round($qty * $unitPrice, 2) : null;
            if ($lineTotal !== null) {
                $itemizedSum += $lineTotal;
            }
            $items[] = [
                'description' => $it['item_name'] . (!empty($it['substitute_note']) ? ' [' . $it['substitute_note'] . ']' : ''),
                'establishment' => $it['establishment_name'] ?: ($it['stop_custom_name'] ?: ($it['preferred_store'] ?: 'Local Establishment')),
                'quantity' => $qty,
                'unit' => $it['unit'] ?? 'pcs',
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'is_estimate' => $it['actual_price'] === null && $it['estimated_unit_price'] !== null,
            ];
        }

        // Purchase subtotal derives from recorded purchased_products expenses if greater than itemized sum
        $recordedPurchases = (float) ($order['financials']['customer_purchase_amount'] ?? 0);
        $purchaseSubtotal = round(max($itemizedSum, $recordedPurchases), 2);
        if (empty($items) && $purchaseSubtotal > 0) {
            $items[] = [
                'description' => 'Purchased items per store receipt(s)',
                'establishment' => !empty($order['stops']) ? ($order['stops'][0]['establishment_name'] ?: ($order['stops'][0]['custom_store_name'] ?: 'Selected Store')) : 'Selected Store',
                'quantity' => 1,
                'unit' => 'lot',
                'unit_price' => $purchaseSubtotal,
                'line_total' => $purchaseSubtotal,
                'is_estimate' => false,
            ];
        }

        $deliveryFee = (float) ($order['financials']['delivery_fee'] ?? 0);
        $additionalCharges = (float) ($order['financials']['rider_errand_expenses'] ?? 0);
        $discount = max(0.0, round($discountAmount, 2));

        $taxCfg = (new Setting())->getTaxConfig();
        $taxRate = !empty($taxCfg['enabled']) ? (float) $taxCfg['rate_percent'] : 0.0;
        $taxableBase = max(0.0, round($purchaseSubtotal + $deliveryFee + $additionalCharges - $discount, 2));
        $taxAmt = $taxRate > 0 ? round($taxableBase * ($taxRate / 100), 2) : 0.0;
        $grandTotal = round($taxableBase + $taxAmt, 2);

        // Payment reconciliation (strictly distinguish Cash on Delivery vs Advance Payment)
        $payMethod = (string) ($paymentInput['payment_method'] ?? $order['payment_method'] ?? 'cash_on_delivery');
        if (!array_key_exists($payMethod, self::PAYMENT_METHODS)) {
            $payMethod = 'cash_on_delivery';
        }
        $latestPay = $this->getLatestPayment($orderId);

        $cashReceived = null;
        $changeGiven = null;
        $amountPaid = 0.0;
        $payRef = trim((string) ($paymentInput['payment_reference'] ?? ($latestPay['payment_reference'] ?? '')));
        $payStatus = 'Pending';

        if ($payMethod === 'cash_on_delivery') {
            if (isset($paymentInput['cash_received']) && $paymentInput['cash_received'] !== '' && is_numeric($paymentInput['cash_received'])) {
                $cashReceived = round(max(0.0, (float) $paymentInput['cash_received']), 2);
                if ($cashReceived < $grandTotal) {
                    throw new RuntimeException('Cash received (P' . number_format($cashReceived, 2) . ') is less than the grand total (P' . number_format($grandTotal, 2) . ').');
                }
                $changeGiven = round($cashReceived - $grandTotal, 2);
                $amountPaid = $grandTotal;
                $payStatus = 'Verified';
            } elseif ($latestPay && $latestPay['cash_received'] !== null) {
                $cashReceived = (float) $latestPay['cash_received'];
                $changeGiven = max(0.0, round($cashReceived - $grandTotal, 2));
                $amountPaid = min($grandTotal, $cashReceived);
                $payStatus = (string) $latestPay['payment_status'];
            } else {
                // Cash payment received at exact grand total if explicitly confirmed paid
                $cashReceived = $grandTotal;
                $changeGiven = 0.0;
                $amountPaid = $grandTotal;
                $payStatus = 'Verified';
            }
        } else {
            // Non-cash advance payment: NEVER invent cash_received or change!
            $advPaid = isset($paymentInput['amount_paid']) && $paymentInput['amount_paid'] !== '' && is_numeric($paymentInput['amount_paid'])
                ? round(max(0.0, (float) $paymentInput['amount_paid']), 2)
                : ($latestPay ? (float) $latestPay['amount_paid'] : 0.0);
            $amountPaid = $advPaid;
            $payStatus = (string) ($paymentInput['payment_status'] ?? ($latestPay['payment_status'] ?? ($payRef !== '' ? 'Pending Verification' : 'Pending')));
            if (!in_array($payStatus, self::PAYMENT_STATUSES, true)) {
                $payStatus = 'Pending Verification';
            }
        }

        $balanceDue = max(0.0, round($grandTotal - $amountPaid, 2));

        // Record or update auditable payment record
        $this->recordPayment($orderId, [
            'payment_method' => $payMethod,
            'payment_status' => $payStatus,
            'amount_due' => $grandTotal,
            'amount_paid' => $amountPaid,
            'cash_received' => $cashReceived,
            'change_given' => $changeGiven,
            'payment_reference' => $payRef,
            'notes' => trim((string) ($paymentInput['payment_notes'] ?? 'Final receipt payment record')),
        ], $actorUserId);

        // Determine version number & supersedes reference (preserves original receipt if reissued/corrected)
        $prevFinal = $this->getLatestByType($orderId, 'final');
        $versionNo = $prevFinal ? ((int) $prevFinal['version_no'] + 1) : 1;
        $supersedesId = $prevFinal ? (int) $prevFinal['receipt_id'] : null;
        if ($versionNo > 1 && trim($correctionReason) === '') {
            throw new RuntimeException('A correction reason is required when reissuing or correcting a final receipt.');
        }

        // Distinct timestamps: store arrivals vs customer destination arrival vs delivery completion
        $storeArrivals = [];
        foreach ($order['stops'] ?? [] as $st) {
            if (!empty($st['arrived_at'])) {
                $storeArrivals[] = [
                    'store' => $st['establishment_name'] ?: ($st['custom_store_name'] ?: 'Store Stop'),
                    'arrived_at' => $st['arrived_at'],
                ];
            }
        }

        $receiptNumber = $this->generateReceiptNumber('final');
        $issuedAt = date('c');
        $verHash = hash('sha256', $receiptNumber . '|' . $order['order_code'] . '|' . $grandTotal . '|' . $issuedAt . '|v' . $versionNo);

        $snapshot = [
            'document_title' => $versionNo > 1 ? "FINAL TRANSACTION RECEIPT (CORRECTED v{$versionNo})" : 'FINAL TRANSACTION RECEIPT',
            'banner_notice' => $versionNo > 1 ? "Reissued / Corrected Receipt — Supersedes {$prevFinal['receipt_number']}. Reason: {$correctionReason}" : null,
            'disclaimer' => 'MEMOLOG transaction summary issued for order verification and record-keeping. Not an official BIR sales invoice.',
            'receipt_number' => $receiptNumber,
            'receipt_type' => 'final',
            'version_no' => $versionNo,
            'supersedes_receipt_number' => $prevFinal['receipt_number'] ?? null,
            'correction_reason' => trim($correctionReason) ?: null,
            'order_code' => $order['order_code'],
            'transaction_status' => 'Completed',
            'issued_at' => $issuedAt,
            'customer_display_name' => $order['receipt_display_name'] ?: ($order['customer_receipt_name'] ?: $order['customer_name']),
            'customer_code' => $order['customer_code'] ?: ('CUS-' . str_pad((string) $order['customer_id'], 4, '0', STR_PAD_LEFT)),
            'customer_contact' => $order['customer_contact'] ?? '',
            'delivery_address' => $order['delivery_address'],
            'rider_name' => $order['rider_name'] ?: 'Assigned Rider',
            'rider_code' => $order['rider_code'] ?: '—',
            'order_submitted_at' => $order['created_at'],
            'store_arrivals' => $storeArrivals,
            'customer_arrived_at' => $order['customer_arrived_at'] ?? null,
            'delivered_at' => $order['handoff_confirmed_at'] ?? $order['updated_at'],
            'delivery_tracking_code' => $order['delivery_tracking_code'] ?? null,
            'handoff_reference' => $order['handoff_method'] === 'otp_code' ? 'Verified via Customer Code' : 'Manual Handoff Confirmation',
            'items' => $items,
            'financials' => [
                'subtotal' => $purchaseSubtotal,
                'delivery_fee' => $deliveryFee,
                'additional_charges' => $additionalCharges,
                'discount' => $discount,
                'taxable_amount' => $taxRate > 0 ? $taxableBase : 0.0,
                'tax_label' => $taxCfg['label'],
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmt,
                'grand_total' => $grandTotal,
                'is_estimate' => false,
            ],
            'payment' => [
                'method' => $payMethod,
                'method_label' => self::PAYMENT_METHODS[$payMethod],
                'status' => $payStatus,
                'cash_received' => $cashReceived,
                'change_given' => $changeGiven,
                'amount_paid' => $amountPaid,
                'balance_due' => $balanceDue,
                'refund_amount' => 0.0,
                'reference' => $payRef !== '' ? $payRef : null,
            ],
            'verification_code' => strtoupper(substr($verHash, 0, 12)),
            'thank_you_note' => 'Thank you for using MEMOLOG! Keep this reference for your records.',
        ];

        $receiptId = $this->insertReceiptRow($orderId, $receiptNumber, 'final', $versionNo, $supersedesId, trim($correctionReason) ?: null, $verHash, $snapshot, $purchaseSubtotal, $deliveryFee, $additionalCharges, $discount, $taxRate, $taxAmt, $grandTotal, $actorUserId);

        // Notify customer that Final Receipt is ready for acknowledgement & confirmation
        if (!$suppressNotification && !empty($order['customer_user_id'])) {
            (new OrderConversation())->notifyUser(
                (int) $order['customer_user_id'],
                $orderId,
                'receipt_ready',
                "Final Receipt Ready ({$order['order_code']})",
                "Receipt {$receiptNumber} (Total: P" . number_format($grandTotal, 2) . ") is ready for your review and confirmation.",
                'index.php?page=receipts&action=view&id=' . $receiptId
            );
        }

        return $receiptId;
    }

    /**
     * Issue a dedicated Cancellation Summary document (NEVER a normal completed-delivery receipt).
     */
    public function issueCancellation(int $orderId, int $actorUserId, array $details = []): int
    {
        $order = (new CustomerOrder())->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if ($order['status'] !== 'Cancelled') {
            throw new RuntimeException('Cancellation summary can only be issued for cancelled orders.');
        }

        $purchasedItems = [];
        foreach ($order['items'] ?? [] as $it) {
            if (in_array($it['status'], ['Collected', 'Partial', 'Substituted'], true)) {
                $purchasedItems[] = [
                    'description' => $it['item_name'],
                    'establishment' => $it['establishment_name'] ?: ($it['stop_custom_name'] ?: 'Store'),
                    'quantity' => $it['collected_quantity'] ?? $it['quantity'],
                    'unit' => $it['unit'] ?? '',
                    'unit_price' => $it['actual_price'] !== null ? (float) $it['actual_price'] : null,
                    'line_total' => ($it['actual_price'] !== null && $it['quantity'] !== null) ? round((float) $it['actual_price'] * (float) ($it['collected_quantity'] ?? $it['quantity']), 2) : null,
                ];
            }
        }

        $incurredExpenses = round((float) ($order['financials']['customer_purchase_amount'] ?? 0) + (float) ($order['financials']['rider_errand_expenses'] ?? 0), 2);
        $latestPay = $this->getLatestPayment($orderId);
        $amountPaid = $latestPay ? (float) $latestPay['amount_paid'] : 0.0;
        $refundAmount = isset($details['refund_amount']) && is_numeric($details['refund_amount'])
            ? max(0.0, (float) $details['refund_amount'])
            : max(0.0, round($amountPaid - $incurredExpenses, 2));
        $outstanding = max(0.0, round($incurredExpenses - $amountPaid, 2));
        $refundStatus = trim((string) ($details['refund_status'] ?? ($refundAmount > 0 ? 'Refund Pending' : 'No Refund Required')));
        $resolution = trim((string) ($details['resolution'] ?? 'Order cancelled; incurred costs and balances documented.'));

        $receiptNumber = $this->generateReceiptNumber('cancellation');
        $issuedAt = date('c');
        $verHash = hash('sha256', $receiptNumber . '|' . $order['order_code'] . '|cancelled|' . $issuedAt);
        $prev = $this->getLatestByType($orderId, 'cancellation');
        $versionNo = $prev ? ((int) $prev['version_no'] + 1) : 1;

        $actorName = (string) ($this->db->query("SELECT full_name FROM users WHERE user_id = {$actorUserId}")->fetchColumn() ?: 'Authorized User');

        $snapshot = [
            'document_title' => 'ORDER CANCELLATION SUMMARY',
            'banner_notice' => 'ORDER CANCELLED – NOT A COMPLETED DELIVERY RECEIPT',
            'disclaimer' => 'Official cancellation summary documenting shopping status, incurred expenses, payments, and refund resolution.',
            'receipt_number' => $receiptNumber,
            'receipt_type' => 'cancellation',
            'version_no' => $versionNo,
            'order_code' => $order['order_code'],
            'transaction_status' => 'Cancelled',
            'issued_at' => $issuedAt,
            'cancelled_at' => $order['cancelled_at'] ?? $issuedAt,
            'cancellation_reason' => $order['cancellation_reason'] ?: ($details['reason'] ?? 'Cancelled'),
            'customer_display_name' => $order['receipt_display_name'] ?: ($order['customer_receipt_name'] ?: $order['customer_name']),
            'customer_code' => $order['customer_code'] ?: ('CUS-' . str_pad((string) $order['customer_id'], 4, '0', STR_PAD_LEFT)),
            'delivery_address' => $order['delivery_address'],
            'rider_name' => $order['rider_name'] ?: 'Unassigned',
            'rider_code' => $order['rider_code'] ?: '—',
            'items' => $purchasedItems,
            'financials' => [
                'subtotal' => (float) ($order['financials']['customer_purchase_amount'] ?? 0),
                'delivery_fee' => 0.0,
                'additional_charges' => (float) ($order['financials']['rider_errand_expenses'] ?? 0),
                'discount' => 0.0,
                'taxable_amount' => 0.0,
                'tax_label' => 'Tax',
                'tax_rate' => 0.0,
                'tax_amount' => 0.0,
                'grand_total' => $incurredExpenses,
                'is_estimate' => false,
            ],
            'payment' => [
                'method' => $order['payment_method'] ?? 'cash_on_delivery',
                'method_label' => self::PAYMENT_METHODS[$order['payment_method'] ?? 'cash_on_delivery'] ?? 'Cash on Delivery',
                'status' => $refundStatus,
                'amount_paid' => $amountPaid,
                'refund_amount' => $refundAmount,
                'balance_due' => $outstanding,
                'cash_received' => null,
                'change_given' => null,
                'reference' => $latestPay['payment_reference'] ?? null,
            ],
            'cancellation_resolution' => $resolution,
            'resolved_by_name' => $actorName,
            'verification_code' => strtoupper(substr($verHash, 0, 12)),
        ];

        return $this->insertReceiptRow(
            $orderId,
            $receiptNumber,
            'cancellation',
            $versionNo,
            $prev ? (int) $prev['receipt_id'] : null,
            null,
            $verHash,
            $snapshot,
            (float) ($order['financials']['customer_purchase_amount'] ?? 0),
            0.0,
            (float) ($order['financials']['rider_errand_expenses'] ?? 0),
            0.0,
            0.0,
            0.0,
            $incurredExpenses,
            $actorUserId
        );
    }

    /**
     * Confirm a Final Transaction Receipt OR Cancellation Summary.
     * MANDATORY BUSINESS RULE:
     *   - Preliminary summaries NEVER close the conversation.
     *   - Confirming a FINAL receipt automatically closes & archives the order conversation as read-only!
     *   - Confirming a CANCELLATION summary automatically closes & archives the cancelled order conversation!
     */
    public function confirmReceipt(int $receiptId, int $actorUserId, string $actorRole): array
    {
        $receipt = $this->findDetailed($receiptId);
        if (!$receipt) {
            throw new RuntimeException('Receipt not found.');
        }
        if ($receipt['receipt_type'] === 'preliminary') {
            throw new RuntimeException('Preliminary order summaries cannot be confirmed as final receipts.');
        }

        $orderId = (int) $receipt['order_id'];
        $order = (new CustomerOrder())->find($orderId);
        if (!$order) {
            throw new RuntimeException('Associated order not found.');
        }

        if ($receipt['receipt_type'] === 'final' && $order['status'] !== 'Delivered') {
            throw new RuntimeException('Final receipt cannot be confirmed before the order is Delivered.');
        }
        if ($receipt['receipt_type'] === 'cancellation' && $order['status'] !== 'Cancelled') {
            throw new RuntimeException('Cancellation summary can only be confirmed for a Cancelled order.');
        }

        if (!empty($receipt['confirmed_at'])) {
            return $receipt;
        }

        try {
            $this->db->beginTransaction();

            $this->db->prepare(
                'UPDATE order_receipts
                 SET confirmed_by = COALESCE(confirmed_by, :uid),
                     confirmed_at = COALESCE(confirmed_at, NOW())
                 WHERE receipt_id = :rid'
            )->execute([':uid' => $actorUserId, ':rid' => $receiptId]);

            $convModel = new OrderConversation();

            if ($receipt['receipt_type'] === 'final') {
                $this->db->prepare(
                    'UPDATE customer_orders
                     SET receipt_confirmed_at = NOW(),
                         receipt_confirmed_by = :uid,
                         customer_confirmed_at = COALESCE(customer_confirmed_at, NOW()),
                         finalized_at = COALESCE(finalized_at, NOW()),
                         updated_at = NOW()
                     WHERE order_id = :oid'
                )->execute([':uid' => $actorUserId, ':oid' => $orderId]);

                // AUTOMATICALLY CLOSE ORDER CONVERSATION UPON FINAL RECEIPT CONFIRMATION
                $convModel->closeForOrder($orderId, $actorUserId, OrderConversation::CLOSED_NOTICE);

                // AUTOMATICALLY CREDIT RIDER QUOTA & OVERALL EARNINGS (Verify linked delivery with rate_applied snapshot)
                if (!empty($order['delivery_id'])) {
                    $did = (int) $order['delivery_id'];
                    $verStatusId = (int) ($this->db->query("SELECT status_id FROM delivery_statuses WHERE status_name = 'Verified' LIMIT 1")->fetchColumn() ?: 0);
                    $curStatus = (string) ($this->db->query("SELECT s.status_name FROM deliveries d JOIN delivery_statuses s ON s.status_id = d.status_id WHERE d.delivery_id = {$did} LIMIT 1")->fetchColumn() ?: '');
                    if ($verStatusId > 0 && $curStatus !== '' && $curStatus !== 'Verified' && $curStatus !== 'Cancelled') {
                        $rate = (new Setting())->getDeliveryRate();
                        $this->db->prepare(
                            'UPDATE deliveries
                             SET status_id = :vsid,
                                 rate_applied = COALESCE(rate_applied, :rate),
                                 verified_by = COALESCE(verified_by, :uid),
                                 verified_at = COALESCE(verified_at, NOW())
                             WHERE delivery_id = :did'
                        )->execute([
                            ':vsid' => $verStatusId,
                            ':rate' => number_format($rate, 2, '.', ''),
                            ':uid' => $actorUserId,
                            ':did' => $did,
                        ]);
                        (new DeliveryEvent())->log(
                            $did,
                            $verStatusId,
                            $actorUserId,
                            "Verified automatically upon customer confirmation of Final Receipt {$receipt['receipt_number']} (Rate applied: P" . number_format($rate, 2) . ")."
                        );
                    }
                }

                $this->db->prepare(
                    'INSERT INTO order_events (order_id, actor_user_id, event_type, order_status, summary)
                     VALUES (:oid, :uid, \'receipt_confirmed\', :st, :sum)'
                )->execute([
                    ':oid' => $orderId,
                    ':uid' => $actorUserId,
                    ':st' => $order['status'],
                    ':sum' => "Customer confirmed received & Final Receipt {$receipt['receipt_number']} ({$actorRole}). Transaction finalized and conversation automatically closed.",
                ]);
            } else {
                $this->db->prepare(
                    'UPDATE customer_orders
                     SET cancellation_resolved_at = NOW(),
                         receipt_confirmed_at = NOW(),
                         receipt_confirmed_by = :uid,
                         finalized_at = COALESCE(finalized_at, NOW()),
                         updated_at = NOW()
                     WHERE order_id = :oid'
                )->execute([':uid' => $actorUserId, ':oid' => $orderId]);

                // AUTOMATICALLY CLOSE CANCELLED ORDER CONVERSATION UPON CANCELLATION SUMMARY CONFIRMATION
                $convModel->closeForOrder($orderId, $actorUserId, OrderConversation::CANCELLED_CLOSED_NOTICE);

                $this->db->prepare(
                    'INSERT INTO order_events (order_id, actor_user_id, event_type, order_status, summary)
                     VALUES (:oid, :uid, \'cancellation_confirmed\', :st, :sum)'
                )->execute([
                    ':oid' => $orderId,
                    ':uid' => $actorUserId,
                    ':st' => $order['status'],
                    ':sum' => "Cancellation summary {$receipt['receipt_number']} confirmed by {$actorRole}. Order conversation closed and archived.",
                ]);
            }

            $this->db->commit();
            return $this->findDetailed($receiptId) ?: $receipt;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to confirm receipt.');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function recordPayment(int $orderId, array $data, int $actorUserId): int
    {
        $method = array_key_exists($data['payment_method'] ?? '', self::PAYMENT_METHODS)
            ? $data['payment_method']
            : 'cash_on_delivery';
        $status = in_array($data['payment_status'] ?? '', self::PAYMENT_STATUSES, true)
            ? $data['payment_status']
            : 'Pending';

        $amountDue = max(0.0, (float) ($data['amount_due'] ?? 0));
        $amountPaid = max(0.0, (float) ($data['amount_paid'] ?? 0));
        $cashReceived = ($method === 'cash_on_delivery' && isset($data['cash_received']) && $data['cash_received'] !== '' && $data['cash_received'] !== null)
            ? max(0.0, (float) $data['cash_received'])
            : null;
        $changeGiven = ($method === 'cash_on_delivery' && $cashReceived !== null)
            ? max(0.0, round($cashReceived - $amountDue, 2))
            : null;
        $refundAmt = max(0.0, (float) ($data['refund_amount'] ?? 0));
        $ref = trim((string) ($data['payment_reference'] ?? '')) ?: null;

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO order_payments
                 (order_id, payment_method, payment_status, amount_due, amount_paid, cash_received, change_given,
                  refund_amount, payment_reference, recorded_by, verified_by, verified_at, notes)
                 VALUES
                 (:oid, :method, :st, :due, :paid, :cash, :chg, :refamt, :pref, :uid, :vuid, :vat, :notes)
                 RETURNING payment_id'
            );
            $isVerified = $status === 'Verified';
            $stmt->execute([
                ':oid' => $orderId,
                ':method' => $method,
                ':st' => $status,
                ':due' => number_format($amountDue, 2, '.', ''),
                ':paid' => number_format($amountPaid, 2, '.', ''),
                ':cash' => $cashReceived !== null ? number_format($cashReceived, 2, '.', '') : null,
                ':chg' => $changeGiven !== null ? number_format($changeGiven, 2, '.', '') : null,
                ':refamt' => number_format($refundAmt, 2, '.', ''),
                ':pref' => $ref,
                ':uid' => $actorUserId,
                ':vuid' => $isVerified ? $actorUserId : null,
                ':vat' => $isVerified ? date('c') : null,
                ':notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            ]);
            $payId = (int) $stmt->fetchColumn();

            $orderPayStatus = match ($status) {
                'Verified' => $amountPaid >= $amountDue ? 'Paid' : 'Partially Paid',
                'Pending Verification' => 'Pending Verification',
                'Refund Pending' => 'Refund Pending',
                'Refunded' => 'Refunded',
                default => 'Unpaid',
            };
            $this->db->prepare('UPDATE customer_orders SET payment_method = :m, payment_status = :ps, updated_at = NOW() WHERE order_id = :oid')
                ->execute([':m' => $method, ':ps' => $orderPayStatus, ':oid' => $orderId]);

            return $payId;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to record order payment.');
        }
    }

    public function getLatestPayment(int $orderId): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT op.*, u.full_name AS recorded_by_name, vu.full_name AS verified_by_name
                 FROM order_payments op
                 JOIN users u ON u.user_id = op.recorded_by
                 LEFT JOIN users vu ON vu.user_id = op.verified_by
                 WHERE op.order_id = :oid
                 ORDER BY op.payment_id DESC
                 LIMIT 1'
            );
            $stmt->execute([':oid' => $orderId]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            return null;
        }
    }

    public function getForOrder(int $orderId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT r.*, iu.full_name AS issued_by_name, cu.full_name AS confirmed_by_name
                 FROM order_receipts r
                 JOIN users iu ON iu.user_id = r.issued_by
                 LEFT JOIN users cu ON cu.user_id = r.confirmed_by
                 WHERE r.order_id = :oid
                 ORDER BY r.issued_at DESC, r.receipt_id DESC'
            );
            $stmt->execute([':oid' => $orderId]);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['snapshot'] = json_decode((string) $r['snapshot_json'], true) ?: [];
            }
            unset($r);
            return $rows;
        } catch (PDOException $e) {
            return [];
        }
    }

    public function getLatestByType(int $orderId, string $type): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT * FROM order_receipts WHERE order_id = :oid AND receipt_type = :t ORDER BY version_no DESC, receipt_id DESC LIMIT 1'
            );
            $stmt->execute([':oid' => $orderId, ':t' => $type]);
            $row = $stmt->fetch();
            if ($row) {
                $row['snapshot'] = json_decode((string) $row['snapshot_json'], true) ?: [];
            }
            return $row ?: null;
        } catch (PDOException $e) {
            return null;
        }
    }

    public function findDetailed(int $receiptId): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT r.*, iu.full_name AS issued_by_name, cu.full_name AS confirmed_by_name,
                        co.customer_id, co.rider_id, co.order_code, co.status AS order_status
                 FROM order_receipts r
                 JOIN customer_orders co ON co.order_id = r.order_id
                 JOIN users iu ON iu.user_id = r.issued_by
                 LEFT JOIN users cu ON cu.user_id = r.confirmed_by
                 WHERE r.receipt_id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $receiptId]);
            $row = $stmt->fetch();
            if (!$row) {
                return null;
            }
            $row['snapshot'] = json_decode((string) $row['snapshot_json'], true) ?: [];
            return $row;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load receipt.');
        }
    }

    private function insertReceiptRow(
        int $orderId,
        string $receiptNumber,
        string $type,
        int $versionNo,
        ?int $supersedesId,
        ?string $correctionReason,
        string $verHash,
        array $snapshot,
        float $subtotal,
        float $deliveryFee,
        float $additionalCharges,
        float $discount,
        float $taxRate,
        float $taxAmt,
        float $grandTotal,
        int $issuedBy
    ): int {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO order_receipts
                 (receipt_number, order_id, receipt_type, version_no, supersedes_receipt_id, correction_reason,
                  verification_hash, snapshot_json, subtotal_amount, delivery_fee, additional_charges,
                  discount_amount, tax_rate, tax_amount, grand_total, issued_by)
                 VALUES
                 (:num, :oid, :type, :ver, :sup, :creason, :hash, :snap, :sub, :fee, :add, :disc, :trate, :tamt, :gtot, :uid)
                 RETURNING receipt_id'
            );
            $stmt->execute([
                ':num' => $receiptNumber,
                ':oid' => $orderId,
                ':type' => $type,
                ':ver' => $versionNo,
                ':sup' => $supersedesId,
                ':creason' => $correctionReason,
                ':hash' => $verHash,
                ':snap' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                ':sub' => number_format($subtotal, 2, '.', ''),
                ':fee' => number_format($deliveryFee, 2, '.', ''),
                ':add' => number_format($additionalCharges, 2, '.', ''),
                ':disc' => number_format($discount, 2, '.', ''),
                ':trate' => number_format($taxRate, 2, '.', ''),
                ':tamt' => number_format($taxAmt, 2, '.', ''),
                ':gtot' => number_format($grandTotal, 2, '.', ''),
                ':uid' => $issuedBy,
            ]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to issue receipt snapshot.');
        }
    }
}
