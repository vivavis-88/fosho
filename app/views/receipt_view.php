<?php
$receipt = $receipt ?? [];
$snap = $receipt['snapshot'] ?? [];
$fin = $snap['financials'] ?? [];
$pay = $snap['payment'] ?? [];
$items = $snap['items'] ?? [];
$storeArrivals = $snap['store_arrivals'] ?? [];
$allReceipts = $allReceipts ?? [];
$canConfirm = !empty($canConfirm);
$backUrl = $backUrl ?? 'index.php?page=dashboard';

$type = (string) ($receipt['receipt_type'] ?? 'final');
$docTitle = (string) ($snap['document_title'] ?? 'TRANSACTION RECEIPT');
$bannerNotice = $snap['banner_notice'] ?? null;
$verCode = (string) ($snap['verification_code'] ?? strtoupper(substr((string) ($receipt['verification_hash'] ?? ''), 0, 12)));

// Deterministic crisp SVG verification matrix generated purely from SHA-256 verification hash
$hashHex = (string) ($receipt['verification_hash'] ?? hash('sha256', (string) ($receipt['receipt_number'] ?? 'MEMOLOG')));
$gridSize = 9;
$cells = [];
for ($r = 0; $r < $gridSize; $r++) {
    for ($c = 0; $c < $gridSize; $c++) {
        $isFinder = ($r < 3 && $c < 3) || ($r < 3 && $c >= $gridSize - 3) || ($r >= $gridSize - 3 && $c < 3);
        if ($isFinder) {
            $on = ($r === 0 || $r === 2 || $c === 0 || $c === 2 || $r === $gridSize - 1 || $r === $gridSize - 3 || $c === $gridSize - 1 || $c === $gridSize - 3 || ($r === 1 && $c === 1) || ($r === 1 && $c === $gridSize - 2) || ($r === $gridSize - 2 && $c === 1));
        } else {
            $idx = (($r * $gridSize) + $c) % strlen($hashHex);
            $on = (hexdec($hashHex[$idx]) % 2) === 1;
        }
        if ($on) {
            $cells[] = [$c, $r];
        }
    }
}
?>
<div class="pos-page-wrap">
    <!-- NON-PRINTABLE ACTION BAR -->
    <div class="pos-action-bar no-print">
        <a href="<?= htmlspecialchars($backUrl) ?>" class="btn alt sm">&larr; Back to Order</a>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn alt sm" onclick="window.print()">Print Receipt</button>
            <a href="index.php?page=receipts&action=pdf&id=<?= (int) $receipt['receipt_id'] ?>" class="btn alt sm">Download PDF</a>
            <?php if ($canConfirm): ?>
                <form method="post" action="index.php?page=receipts&action=confirm" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="receipt_id" value="<?= (int) $receipt['receipt_id'] ?>">
                    <button type="submit" class="btn ok sm">
                        <?= $type === 'cancellation' ? 'Confirm Cancellation Summary' : 'CONFIRM RECEIVED &amp; RECEIPT' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($flash)): ?>
        <div class="alert-box <?= htmlspecialchars($flash['type']) ?> no-print" style="max-width:480px;margin:0 auto 14px;">
            <span><?= htmlspecialchars($flash['message']) ?></span>
        </div>
    <?php endif; ?>

    <!-- MINIMALIST POS RECEIPT PAPER -->
    <article class="pos-receipt-paper" id="posReceiptPaper">
        <header class="pos-header">
            <div class="pos-brand">MEMOLOG</div>
            <div class="pos-sub">Local Errand &amp; Delivery Transaction System</div>
            <div class="pos-doc-title"><?= htmlspecialchars($docTitle) ?></div>
            <?php if (!empty($bannerNotice)): ?>
                <div class="pos-notice-banner <?= $type === 'preliminary' ? 'is-prelim' : ($type === 'cancellation' ? 'is-cancel' : 'is-reissue') ?>">
                    <?= htmlspecialchars((string) $bannerNotice) ?>
                </div>
            <?php endif; ?>
        </header>

        <hr class="pos-rule">

        <section class="pos-meta">
            <div class="pos-kv"><span>Receipt No.</span><strong class="mono"><?= htmlspecialchars((string) ($snap['receipt_number'] ?? $receipt['receipt_number'])) ?></strong></div>
            <div class="pos-kv"><span>Order Ref.</span><strong class="mono"><?= htmlspecialchars((string) ($snap['order_code'] ?? $receipt['order_code'])) ?></strong></div>
            <div class="pos-kv"><span>Issued</span><span class="mono"><?= date('Y-m-d H:i', strtotime((string) ($snap['issued_at'] ?? $receipt['issued_at']))) ?></span></div>
            <div class="pos-kv"><span>Status</span><strong><?= htmlspecialchars((string) ($snap['transaction_status'] ?? $snap['order_status'] ?? $receipt['order_status'])) ?></strong></div>
            <?php if (!empty($snap['supersedes_receipt_number'])): ?>
                <div class="pos-kv"><span>Supersedes</span><span class="mono"><?= htmlspecialchars((string) $snap['supersedes_receipt_number']) ?></span></div>
            <?php endif; ?>
        </section>

        <hr class="pos-rule">

        <section class="pos-meta">
            <div class="pos-kv"><span>Customer</span><strong><?= htmlspecialchars((string) ($snap['customer_display_name'] ?? 'Customer')) ?></strong></div>
            <div class="pos-kv"><span>Customer Ref.</span><span class="mono"><?= htmlspecialchars((string) ($snap['customer_code'] ?? '—')) ?></span></div>
            <?php if (!empty($snap['customer_contact']) && $snap['customer_contact'] !== 'Not provided'): ?>
                <div class="pos-kv"><span>Contact</span><span class="mono"><?= htmlspecialchars((string) $snap['customer_contact']) ?></span></div>
            <?php endif; ?>
            <div class="pos-kv pos-kv-stack"><span>Delivery Address</span><span><?= htmlspecialchars((string) ($snap['delivery_address'] ?? '—')) ?></span></div>
            <div class="pos-kv"><span>Rider</span><span><?= htmlspecialchars((string) ($snap['rider_name'] ?? '—')) ?> <span class="mono">(<?= htmlspecialchars((string) ($snap['rider_code'] ?? '—')) ?>)</span></span></div>
        </section>

        <?php if (!empty($storeArrivals) || !empty($snap['customer_arrived_at']) || !empty($snap['delivered_at']) || !empty($snap['cancelled_at'])): ?>
        <hr class="pos-rule">
        <section class="pos-meta">
            <div class="pos-section-lbl">TIMELINE</div>
            <?php if (!empty($snap['order_submitted_at'])): ?>
                <div class="pos-kv"><span>Order Submitted</span><span class="mono"><?= date('M d, H:i', strtotime((string) $snap['order_submitted_at'])) ?></span></div>
            <?php endif; ?>
            <?php foreach ($storeArrivals as $sa): ?>
                <div class="pos-kv"><span>Store Arrival (<?= htmlspecialchars((string) $sa['store']) ?>)</span><span class="mono"><?= date('M d, H:i', strtotime((string) $sa['arrived_at'])) ?></span></div>
            <?php endforeach; ?>
            <?php if (!empty($snap['customer_arrived_at'])): ?>
                <div class="pos-kv"><span>Arrived at Customer</span><span class="mono"><?= date('M d, H:i', strtotime((string) $snap['customer_arrived_at'])) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($snap['delivered_at'])): ?>
                <div class="pos-kv"><span>Delivery Completed</span><span class="mono"><?= date('M d, H:i', strtotime((string) $snap['delivered_at'])) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($snap['cancelled_at'])): ?>
                <div class="pos-kv"><span>Cancelled At</span><span class="mono"><?= date('M d, H:i', strtotime((string) $snap['cancelled_at'])) ?></span></div>
                <div class="pos-kv pos-kv-stack"><span>Cancellation Reason</span><span><?= htmlspecialchars((string) ($snap['cancellation_reason'] ?? '—')) ?></span></div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <hr class="pos-rule">

        <section class="pos-items">
            <div class="pos-section-lbl"><?= $type === 'preliminary' ? 'REQUESTED ITEMS (ESTIMATED)' : 'ITEMIZED DETAILS' ?></div>
            <?php if (empty($items)): ?>
                <div class="pos-empty-note">No itemized purchases recorded.</div>
            <?php else: ?>
                <table class="pos-items-table">
                    <thead>
                        <tr>
                            <th>Product / Store</th>
                            <th class="num">Qty</th>
                            <th class="num">Unit</th>
                            <th class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td>
                                    <div class="pos-item-name"><?= htmlspecialchars((string) ($it['description'] ?? 'Item')) ?></div>
                                    <?php if (!empty($it['establishment'])): ?>
                                        <div class="pos-item-sub"><?= htmlspecialchars((string) $it['establishment']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="num mono"><?= $it['quantity'] !== null ? htmlspecialchars(rtrim(rtrim(number_format((float) $it['quantity'], 2, '.', ''), '0'), '.')) : '—' ?></td>
                                <td class="num mono">
                                    <?= $it['unit_price'] !== null ? '&#8369;' . number_format((float) $it['unit_price'], 2) : ($type === 'preliminary' ? '<span class="pos-tbc">TBC</span>' : '—') ?>
                                </td>
                                <td class="num mono">
                                    <?= $it['line_total'] !== null ? '&#8369;' . number_format((float) $it['line_total'], 2) : ($type === 'preliminary' ? '<span class="pos-tbc">Price to be confirmed</span>' : '—') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <hr class="pos-rule">

        <section class="pos-totals">
            <?php $hasUnknown = !empty($fin['has_unknown_prices']) || ($type === 'preliminary' && ($fin['subtotal'] ?? null) === null); ?>
            <div class="pos-kv">
                <span><?= $type === 'preliminary' ? 'Est. Purchase Subtotal' : 'Purchase Subtotal' ?></span>
                <span class="mono">
                    <?php if ($hasUnknown && ($fin['subtotal'] ?? null) === null): ?>
                        <em>Price to be confirmed</em>
                    <?php else: ?>
                        &#8369;<?= number_format((float) ($fin['subtotal'] ?? 0), 2) ?><?= $hasUnknown ? ' + TBC' : '' ?>
                    <?php endif; ?>
                </span>
            </div>
            <div class="pos-kv"><span>Delivery / Service Fee</span><span class="mono">&#8369;<?= number_format((float) ($fin['delivery_fee'] ?? 0), 2) ?></span></div>
            <?php if ((float) ($fin['additional_charges'] ?? 0) > 0): ?>
                <div class="pos-kv"><span>Additional Charges</span><span class="mono">&#8369;<?= number_format((float) $fin['additional_charges'], 2) ?></span></div>
            <?php endif; ?>
            <?php if ((float) ($fin['discount'] ?? 0) > 0): ?>
                <div class="pos-kv"><span>Discount</span><span class="mono">-&#8369;<?= number_format((float) $fin['discount'], 2) ?></span></div>
            <?php endif; ?>
            <?php if ((float) ($fin['tax_rate'] ?? 0) > 0): ?>
                <div class="pos-kv pos-muted-line"><span>Taxable Amount</span><span class="mono"><?= $hasUnknown ? 'To be confirmed' : ('&#8369;' . number_format((float) ($fin['taxable_amount'] ?? 0), 2)) ?></span></div>
                <div class="pos-kv"><span><?= htmlspecialchars((string) ($fin['tax_label'] ?? 'Tax')) ?> (<?= number_format((float) $fin['tax_rate'], 2) ?>%)</span><span class="mono"><?= $hasUnknown ? 'To be confirmed' : ('&#8369;' . number_format((float) ($fin['tax_amount'] ?? 0), 2)) ?></span></div>
            <?php else: ?>
                <div class="pos-kv pos-muted-line"><span>Tax</span><span class="mono">Not applicable</span></div>
            <?php endif; ?>
            <div class="pos-grand-total">
                <span><?= $type === 'preliminary' ? 'ESTIMATED TOTAL' : ($type === 'cancellation' ? 'INCURRED TOTAL' : 'FINAL TOTAL') ?></span>
                <strong class="mono">
                    <?php if ($hasUnknown): ?>
                        &#8369;<?= number_format((float) ($fin['grand_total'] ?? $receipt['grand_total'] ?? 0), 2) ?> + Items TBC
                    <?php else: ?>
                        &#8369;<?= number_format((float) ($fin['grand_total'] ?? $receipt['grand_total'] ?? 0), 2) ?>
                    <?php endif; ?>
                </strong>
            </div>
        </section>

        <hr class="pos-rule">

        <section class="pos-meta">
            <div class="pos-section-lbl">PAYMENT DETAILS</div>
            <div class="pos-kv"><span>Payment Mode</span><strong><?= htmlspecialchars((string) ($pay['method_label'] ?? 'Cash on Delivery')) ?></strong></div>
            <div class="pos-kv"><span>Payment Status</span><strong><?= htmlspecialchars((string) ($pay['status'] ?? 'Pending')) ?></strong></div>
            <?php if (($pay['method'] ?? '') === 'cash_on_delivery' && $pay['cash_received'] !== null): ?>
                <div class="pos-kv"><span>Cash Received</span><span class="mono">&#8369;<?= number_format((float) $pay['cash_received'], 2) ?></span></div>
                <div class="pos-kv"><span>Change</span><span class="mono">&#8369;<?= number_format((float) ($pay['change_given'] ?? 0), 2) ?></span></div>
            <?php elseif (($pay['method'] ?? '') === 'advance_payment'): ?>
                <div class="pos-kv"><span>Advance Payment</span><span class="mono">&#8369;<?= number_format((float) ($pay['amount_paid'] ?? 0), 2) ?></span></div>
                <?php if (!empty($pay['reference'])): ?>
                    <div class="pos-kv"><span>Payment Ref.</span><span class="mono"><?= htmlspecialchars((string) $pay['reference']) ?></span></div>
                <?php endif; ?>
            <?php else: ?>
                <div class="pos-kv"><span>Amount Paid</span><span class="mono">&#8369;<?= number_format((float) ($pay['amount_paid'] ?? 0), 2) ?></span></div>
            <?php endif; ?>
            <?php if (isset($pay['balance_due']) && (float) $pay['balance_due'] > 0): ?>
                <div class="pos-kv"><span>Remaining Balance</span><strong class="mono">&#8369;<?= number_format((float) $pay['balance_due'], 2) ?></strong></div>
            <?php endif; ?>
            <?php if ((float) ($pay['refund_amount'] ?? 0) > 0): ?>
                <div class="pos-kv"><span>Refund Amount</span><strong class="mono">&#8369;<?= number_format((float) $pay['refund_amount'], 2) ?></strong></div>
            <?php endif; ?>
            <?php if ($type === 'cancellation' && !empty($snap['cancellation_resolution'])): ?>
                <div class="pos-kv pos-kv-stack" style="margin-top:6px;"><span>Resolution</span><span><?= htmlspecialchars((string) $snap['cancellation_resolution']) ?></span></div>
            <?php endif; ?>
        </section>

        <?php if (!empty($receipt['confirmed_at'])): ?>
        <hr class="pos-rule">
        <section class="pos-confirmed-stamp">
            CONFIRMED BY <?= strtoupper(htmlspecialchars((string) ($receipt['confirmed_by_name'] ?? 'CUSTOMER'))) ?> · <?= date('Y-m-d H:i', strtotime((string) $receipt['confirmed_at'])) ?>
        </section>
        <?php endif; ?>

        <hr class="pos-rule">

        <footer class="pos-footer">
            <div class="pos-qr-row">
                <svg class="pos-qr" viewBox="0 0 <?= $gridSize ?> <?= $gridSize ?>" width="56" height="56" aria-label="Receipt verification code">
                    <rect width="<?= $gridSize ?>" height="<?= $gridSize ?>" fill="#ffffff"/>
                    <?php foreach ($cells as [$cx, $cy]): ?>
                        <rect x="<?= $cx ?>" y="<?= $cy ?>" width="1" height="1" fill="#111111"/>
                    <?php endforeach; ?>
                </svg>
                <div class="pos-ver-meta">
                    <div class="pos-ver-lbl">VERIFICATION CODE</div>
                    <div class="mono pos-ver-code"><?= htmlspecialchars($verCode) ?></div>
                    <?php if (!empty($snap['handoff_reference'])): ?>
                        <div class="pos-item-sub"><?= htmlspecialchars((string) $snap['handoff_reference']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <p class="pos-disclaimer"><?= htmlspecialchars((string) ($snap['disclaimer'] ?? 'MEMOLOG transaction summary issued for order verification and record-keeping. Not an official BIR sales invoice.')) ?></p>
            <?php if (!empty($snap['thank_you_note'])): ?>
                <p class="pos-thanks"><?= htmlspecialchars((string) $snap['thank_you_note']) ?></p>
            <?php endif; ?>
        </footer>
    </article>

    <?php if (count($allReceipts) > 1): ?>
    <div class="pos-history-bar no-print">
        <span class="muted small">Document History for <?= htmlspecialchars((string) $receipt['order_code']) ?>:</span>
        <div class="d-flex gap-2 flex-wrap">
            <?php foreach ($allReceipts as $ar): ?>
                <a href="index.php?page=receipts&action=view&id=<?= (int) $ar['receipt_id'] ?>"
                   class="btn <?= (int) $ar['receipt_id'] === (int) $receipt['receipt_id'] ? '' : 'alt' ?> sm">
                    <?= htmlspecialchars($ar['receipt_number']) ?> (<?= ucfirst($ar['receipt_type']) ?> v<?= (int) $ar['version_no'] ?>)
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
