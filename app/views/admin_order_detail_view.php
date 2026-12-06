<?php
$oid = (int) $order['order_id'];
$fin = $order['financials'] ?? [];
$prog = CustomerOrder::summarizeProgress($order['items'] ?? [], $order['stops'] ?? []);
$tone = match ($order['status']) {
    'Delivered' => 'ok',
    'Cancelled' => 'bad',
    'Needs Attention' => 'warn',
    'Ready for Delivery', 'Out for Delivery' => 'accent',
    default => 'muted',
};
?>

<div class="btns" style="margin-bottom:var(--s4);">
    <a href="index.php?page=orders" class="btn alt sm">&larr; Back to Customer Orders</a>
    <a href="index.php?page=customers&action=detail&id=<?= (int) $order['customer_id'] ?>" class="btn alt sm">View Customer Record</a>
    <?php if (!empty($order['delivery_id'])): ?>
        <a href="index.php?page=deliveries&action=detail&id=<?= (int) $order['delivery_id'] ?>" class="btn sm">
            Open Delivery <?= htmlspecialchars($order['delivery_tracking_code'] ?? '') ?> &rarr;
        </a>
    <?php endif; ?>
</div>

<div class="grid" style="margin-bottom:var(--s4);">
    <!-- Order Summary & Original Request -->
    <div class="card s2 anim-in">
        <div class="ws-panel-head" style="margin-bottom:var(--s3);">
            <div>
                <h2 style="margin:0;"><?= htmlspecialchars($order['order_code']) ?></h2>
                <span class="muted" style="font-size:12.5px;">Created <?= date('M d, Y H:i', strtotime($order['created_at'])) ?> by <?= htmlspecialchars($order['created_by_name']) ?></span>
            </div>
            <span class="st-tag st-<?= $tone ?>">
                <span class="st-dot"></span><?= htmlspecialchars($order['status']) ?>
            </span>
        </div>

        <div class="li"><span>Order Progress</span><b><?= htmlspecialchars($prog['item_summary_label']) ?> &middot; <?= htmlspecialchars($prog['stop_summary_label']) ?></b></div>

        <div class="li"><span>Customer</span><b><?= htmlspecialchars($order['customer_name']) ?> (<?= htmlspecialchars($order['customer_contact']) ?>)</b></div>
        <?php
        $addrDetail = $order['address_detail'] ?? null;
        $privStatus = (string) ($order['address_privacy_status'] ?? 'active');
        $precKey = (string) ($addrDetail['location_precision'] ?? $order['delivery_precision'] ?? 'manual_text');
        ?>
        <div class="li">
            <div>
                <span>Delivery Destination</span>
                <small>
                    <?php if ($privStatus !== 'active'): ?>
                        <?= htmlspecialchars($privacyLabels[$privStatus] ?? 'Redacted') ?>
                        <?php if (!empty($addrDetail['redacted_at'])): ?>
                            &middot; <?= date('M d, Y H:i', strtotime($addrDetail['redacted_at'])) ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <?= htmlspecialchars($precisionLabels[$precKey] ?? 'Delivery location') ?>
                        <?= !empty($addrDetail['is_temporary']) ? ' · Order-specific' : ' · Saved profile address' ?>
                    <?php endif; ?>
                </small>
            </div>
            <div style="text-align:right;">
                <b><?= htmlspecialchars($order['delivery_address']) ?></b>
                <?php if ($privStatus === 'active' && !empty($addrDetail['landmarks_directions'])): ?>
                    <small><?= htmlspecialchars($addrDetail['landmarks_directions']) ?></small>
                <?php endif; ?>
            </div>
        </div>
        <div class="li"><span>Assigned Rider</span><b><?= htmlspecialchars($order['rider_name'] ? ($order['rider_code'] . ' - ' . $order['rider_name']) : 'Unassigned') ?></b></div>
        <div class="li">
            <span>Linked Delivery</span>
            <b>
                <?php if (!empty($order['delivery_id'])): ?>
                    <a href="index.php?page=deliveries&action=detail&id=<?= (int) $order['delivery_id'] ?>" class="text-link">
                        <?= htmlspecialchars($order['delivery_tracking_code']) ?> &middot; <?= htmlspecialchars($order['delivery_status_name']) ?>
                    </a>
                <?php else: ?>
                    <span class="muted">Not started yet</span>
                <?php endif; ?>
            </b>
        </div>
        <div class="li">
            <span>Customer Handoff</span>
            <b>
                <?php if (!empty($order['handoff_confirmed_at'])): ?>
                    Confirmed (<?= htmlspecialchars($order['handoff_method'] ?? '') ?>) &middot; <?= date('M d, H:i', strtotime($order['handoff_confirmed_at'])) ?>
                <?php else: ?>
                    <details class="ws-disclosure" style="display:inline-block;">
                        <summary class="text-link" style="font-size:12.5px;">Pending &middot; Show Customer Code (Admin)</summary>
                        <div class="muted" style="font-size:12px;margin-top:4px;">
                            Customer-only code (hidden from rider): <strong class="mono"><?= htmlspecialchars((string) ($order['handoff_code'] ?? '—')) ?></strong>
                        </div>
                    </details>
                <?php endif; ?>
            </b>
        </div>

        <div class="ws-section" style="margin-top:var(--s3);">
            <h3 style="margin-bottom:6px;">Original Customer Note (Preserved)</h3>
            <blockquote class="ws-original-note"><?= nl2br(htmlspecialchars($order['original_note'])) ?></blockquote>
            <?php if (!empty($order['additional_instructions'])): ?>
                <p class="ws-instr-line"><strong>Instructions</strong>: <?= htmlspecialchars($order['additional_instructions']) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Financial Separation & Oversight Controls -->
    <div class="card s2 anim-in">
        <h2>Financial Breakdown &amp; Assignment</h2>
        <p class="muted" style="font-size:12.5px;margin-bottom:var(--s3);">
            Shopping purchases and errand expenses are tracked separately from verified rider delivery earnings.
        </p>

        <div class="li"><span>Customer Purchase Amount</span><b class="mono">P<?= number_format((float) ($fin['customer_purchase_amount'] ?? 0), 2) ?></b></div>
        <div class="li"><span>Delivery Fee (Snapshot / Est.)</span><b class="mono">P<?= number_format((float) ($fin['delivery_fee'] ?? 0), 2) ?></b></div>
        <div class="li"><span>Rider Errand &amp; Cancellation Expenses</span><b class="mono">P<?= number_format((float) ($fin['rider_errand_expenses'] ?? 0), 2) ?></b></div>
        <div class="li"><span>Hub Remittance</span><b class="mono">P<?= number_format((float) ($fin['hub_remittance'] ?? 0), 2) ?></b></div>
        <div class="li"><span>Rider Verified Gross Earnings</span><b class="mny">P<?= number_format((float) ($fin['verified_gross_earnings'] ?? 0), 2) ?></b></div>
        <div class="li"><span>Rider Verified Net Earnings</span><b class="mny">P<?= number_format((float) ($fin['verified_net_earnings'] ?? 0), 2) ?></b></div>

        <form method="post" action="index.php?page=orders&action=updateAssignment" class="ws-subform" style="margin-top:var(--s3);">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="order_id" value="<?= $oid ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label>Assigned Rider</label>
                    <select name="rider_id" class="f">
                        <option value="">Unassigned</option>
                        <?php foreach ($riders as $r): ?>
                            <option value="<?= (int) $r['rider_id'] ?>" <?= ((int) ($order['rider_id'] ?? 0) === (int) $r['rider_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($r['rider_code'] . ' - ' . $r['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Hub Remittance (PHP)</label>
                    <input type="number" step="0.01" min="0" name="hub_remittance_amount" value="<?= number_format((float) ($order['hub_remittance_amount'] ?? 0), 2, '.', '') ?>">
                </div>
            </div>
            <div class="btns" style="margin-top:10px;">
                <button type="submit" class="btn sm">Save Assignment / Remittance</button>
            </div>
        </form>

        <!-- Authorized Address Privacy Control (Completed / Cancelled Orders Only) -->
        <?php if (in_array($order['status'], ['Delivered', 'Cancelled'], true)): ?>
            <div class="ws-section" style="margin-top:var(--s4);padding-bottom:0;border-bottom:0;">
                <div class="ws-section-head">
                    <h3 style="margin:0;">Address Privacy Control</h3>
                    <span class="st-tag st-<?= ($privStatus === 'active') ? 'muted' : 'ok' ?>">
                        <span class="st-dot"></span><?= htmlspecialchars($privacyLabels[$privStatus] ?? $privStatus) ?>
                    </span>
                </div>
                <?php if ($privStatus === 'active'): ?>
                    <p class="muted" style="font-size:12px;margin-bottom:10px;">
                        Anonymizing replaces the street address and coordinates with the general locality. Deleting removes the precise address completely. Earnings, expenses, and audit records are never destroyed.
                    </p>
                    <form method="post" action="index.php?page=orders&action=redactAddress"
                          data-confirm="Apply this address privacy action? Precise street/GPS details will be removed while preserving delivery totals, rider earnings, and audit records."
                          data-confirm-title="Confirm Address Privacy Action">
                        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <div class="ws-quick-row">
                            <select name="privacy_mode" class="f" style="max-width:210px;">
                                <option value="anonymized">Anonymize (Keep City/Area)</option>
                                <option value="deleted">Delete Precise Address</option>
                            </select>
                            <input type="text" name="reason" placeholder="Reason (optional, e.g. Customer request)">
                            <button type="submit" class="btn alt sm">Apply Privacy Action</button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="muted" style="font-size:12.5px;">
                        Precise residential address has been <?= htmlspecialchars($privStatus) ?>.
                        <?php if (!empty($addrDetail['redaction_reason'])): ?>
                            Reason: <?= htmlspecialchars($addrDetail['redaction_reason']) ?>.
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Organized Products & Shopping Stops -->
<div class="grid" style="margin-bottom:var(--s4);">
    <div class="card s2 anim-in">
        <h2>Organized Items (<?= count($order['items'] ?? []) ?>)</h2>
        <?php if (empty($order['items'])): ?>
            <p class="muted">No items organized for this order yet.</p>
        <?php else: ?>
            <div class="ws-items-table-wrap">
                <table class="ws-clean-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Qty</th>
                            <th>Store / Category</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order['items'] as $it): ?>
                            <?php
                            $itTone = match ($it['status']) {
                                'Collected', 'Substituted' => 'ok',
                                'Unavailable', 'Cancelled' => 'bad',
                                'Partial' => 'warn',
                                default => 'muted',
                            };
                            ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($it['item_name']) ?></strong>
                                    <?php if (!empty($it['specifications'])): ?>
                                        <div class="muted" style="font-size:12px;"><?= htmlspecialchars($it['specifications']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($it['substitute_note'])): ?>
                                        <div class="txt-warn" style="font-size:12px;"><?= htmlspecialchars($it['substitute_note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="mono">
                                    <?= $it['quantity'] !== null ? rtrim(rtrim((string) $it['quantity'], '0'), '.') . ' ' . htmlspecialchars((string) ($it['unit'] ?? '')) : '—' ?>
                                </td>
                                <td><?= htmlspecialchars($it['establishment_name'] ?: ($it['stop_custom_name'] ?: ($it['suggested_category'] ?: 'Unassigned'))) ?></td>
                                <td><span class="st-tag st-<?= $itTone ?>"><span class="st-dot"></span><?= htmlspecialchars($it['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card s2 anim-in">
        <h2>Collection Stops (<?= count($order['stops'] ?? []) ?>)</h2>
        <?php if (empty($order['stops'])): ?>
            <p class="muted">No shopping stops recorded yet.</p>
        <?php else: ?>
            <?php foreach ($order['stops'] as $st): ?>
                <div class="li">
                    <div>
                        <b><?= htmlspecialchars($st['establishment_name'] ?: ($st['custom_store_name'] ?: 'Stop #' . $st['stop_order'])) ?></b>
                        <small>
                            <?= htmlspecialchars($st['establishment_address'] ?: ($st['custom_store_address'] ?: 'No address recorded')) ?>
                            <?php if (!empty($st['arrived_at'])): ?>
                                &middot; Arrived <?= date('H:i', strtotime($st['arrived_at'])) ?> (<?= htmlspecialchars($st['arrival_method'] ?? 'manual') ?>)
                            <?php endif; ?>
                        </small>
                    </div>
                    <span class="st-tag st-<?= ($st['status'] === 'Collected') ? 'ok' : (($st['status'] === 'Unavailable') ? 'bad' : 'muted') ?>">
                        <span class="st-dot"></span><?= htmlspecialchars($st['status']) ?>
                    </span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Expense Policy Review -->
<div class="card anim-in" style="margin-bottom:var(--s4);">
    <h2>Recorded Expenses &amp; Hub Policy Review</h2>
    <?php if (empty($order['expenses'])): ?>
        <p class="muted">No expenses recorded for this order.</p>
    <?php else: ?>
        <div class="ws-items-table-wrap">
            <table class="ws-clean-table">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Description &amp; Receipt</th>
                        <th>Recorded By</th>
                        <th class="n">Amount</th>
                        <th>Hub Policy Decision</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order['expenses'] as $ex): ?>
                        <tr>
                            <td><?= htmlspecialchars($expenseTypes[$ex['expense_type']] ?? $ex['expense_type']) ?></td>
                            <td>
                                <strong><?= htmlspecialchars($ex['description']) ?></strong>
                                <?php if (!empty($ex['receipt_ref'])): ?>
                                    <div class="muted" style="font-size:12px;">Ref: <?= htmlspecialchars($ex['receipt_ref']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($ex['admin_note'])): ?>
                                    <div class="muted" style="font-size:12px;">Admin Note: <?= htmlspecialchars($ex['admin_note']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($ex['recorded_by_name']) ?>
                                <div class="muted" style="font-size:11.5px;"><?= date('M d, H:i', strtotime($ex['created_at'])) ?></div>
                            </td>
                            <td class="n mono">P<?= number_format((float) $ex['amount'], 2) ?></td>
                            <td>
                                <form method="post" action="index.php?page=orders&action=reviewExpense" class="ws-quick-row">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                    <input type="hidden" name="expense_id" value="<?= (int) $ex['expense_id'] ?>">
                                    <select name="policy_status" class="f" style="min-width:165px;">
                                        <?php foreach ($expensePolicies as $pol): ?>
                                            <option value="<?= htmlspecialchars($pol) ?>" <?= ($ex['policy_status'] === $pol) ? 'selected' : '' ?>><?= htmlspecialchars($pol) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="admin_note" value="<?= htmlspecialchars((string) ($ex['admin_note'] ?? '')) ?>" placeholder="Policy note..." style="min-width:130px;">
                                    <button type="submit" class="btn alt sm">Apply</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Receipts, Payment Verification & Authorized Conversation Audit -->
<?php
$receipts = $order['receipts'] ?? [];
$latestPay = $order['latest_payment'] ?? null;
$conv = $order['conversation'] ?? null;
$supportRequests = $order['support_requests'] ?? [];
$convMessages = $messages ?? [];
?>
<div class="grid" style="margin-bottom:var(--s4);">
    <div class="card s2 anim-in">
        <h2>Transaction Receipts &amp; Payment Audit</h2>
        <div class="li">
            <span>Payment Method / Status</span>
            <b><?= htmlspecialchars(OrderReceipt::PAYMENT_METHODS[$order['payment_method'] ?? 'cash_on_delivery'] ?? 'COD') ?> &middot; <?= htmlspecialchars((string) ($order['payment_status'] ?? 'Unpaid')) ?></b>
        </div>
        <?php if ($latestPay): ?>
            <div class="li">
                <span>Latest Payment Record</span>
                <b class="mono">Paid P<?= number_format((float) $latestPay['amount_paid'], 2) ?> / Due P<?= number_format((float) $latestPay['amount_due'], 2) ?> (<?= htmlspecialchars($latestPay['payment_status']) ?>)</b>
            </div>
            <?php if (!empty($latestPay['payment_reference'])): ?>
                <div class="li"><span>Reference</span><b class="mono"><?= htmlspecialchars($latestPay['payment_reference']) ?></b></div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($receipts)): ?>
            <div style="margin-top:12px;">
                <?php foreach ($receipts as $rec): ?>
                    <div class="li">
                        <div>
                            <b><?= htmlspecialchars($rec['receipt_number']) ?></b>
                            <span class="st-tag st-<?= $rec['receipt_type'] === 'final' ? 'ok' : ($rec['receipt_type'] === 'cancellation' ? 'warn' : 'muted') ?>" style="margin-left:6px;">
                                <?= ucfirst($rec['receipt_type']) ?> v<?= (int) $rec['version_no'] ?>
                            </span>
                            <small>Total P<?= number_format((float) $rec['grand_total'], 2) ?> &middot; <?= !empty($rec['confirmed_at']) ? 'Confirmed ' . date('M d, H:i', strtotime($rec['confirmed_at'])) : 'Pending Confirmation' ?></small>
                        </div>
                        <div class="btns">
                            <a href="index.php?page=receipts&action=view&id=<?= (int) $rec['receipt_id'] ?>" class="btn alt sm">View</a>
                            <a href="index.php?page=receipts&action=pdf&id=<?= (int) $rec['receipt_id'] ?>" class="btn alt sm">PDF</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <details class="ws-disclosure" style="margin-top:12px;">
            <summary class="btn alt sm">Record / Verify Payment or Refund</summary>
            <form method="post" action="index.php?page=orders&action=recordPayment" class="ws-subform">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="order_id" value="<?= $oid ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Method</label>
                        <select name="payment_method" class="f">
                            <option value="cash_on_delivery" <?= ($order['payment_method'] ?? '') === 'cash_on_delivery' ? 'selected' : '' ?>>Cash on Delivery</option>
                            <option value="advance_payment" <?= ($order['payment_method'] ?? '') === 'advance_payment' ? 'selected' : '' ?>>Advance Payment</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="payment_status" class="f">
                            <?php foreach (($paymentStatuses ?? OrderReceipt::PAYMENT_STATUSES) as $ps): ?>
                                <option value="<?= htmlspecialchars($ps) ?>" <?= (($latestPay['payment_status'] ?? '') === $ps) ? 'selected' : '' ?>><?= htmlspecialchars($ps) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Amount Due (P)</label>
                        <input type="number" step="0.01" min="0" name="amount_due" value="<?= number_format((float) ($latestPay['amount_due'] ?? 0), 2, '.', '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Amount Paid (P)</label>
                        <input type="number" step="0.01" min="0" name="amount_paid" value="<?= number_format((float) ($latestPay['amount_paid'] ?? 0), 2, '.', '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Refund Amount (P)</label>
                        <input type="number" step="0.01" min="0" name="refund_amount" value="<?= number_format((float) ($latestPay['refund_amount'] ?? 0), 2, '.', '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Payment Reference</label>
                        <input type="text" name="payment_reference" value="<?= htmlspecialchars((string) ($latestPay['payment_reference'] ?? '')) ?>">
                    </div>
                </div>
                <div class="btns" style="margin-top:10px;">
                    <button type="submit" class="btn sm">Save Payment Audit</button>
                </div>
            </form>
        </details>

        <?php if ($order['status'] === 'Delivered'): ?>
        <details class="ws-disclosure" style="margin-top:10px;">
            <summary class="btn alt sm">Issue / Reissue Corrected Final Receipt</summary>
            <form method="post" action="index.php?page=receipts&action=reissue" class="ws-subform">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="order_id" value="<?= $oid ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Discount (PHP)</label>
                        <input type="number" step="0.01" min="0" name="discount_amount" value="0.00">
                    </div>
                    <div class="form-group">
                        <label>Correction Reason (required for v2+)</label>
                        <input type="text" name="correction_reason" placeholder="e.g. Updated item receipt total">
                    </div>
                </div>
                <div class="btns" style="margin-top:10px;">
                    <button type="submit" class="btn sm">Issue Final / Corrected Receipt</button>
                </div>
            </form>
        </details>
        <?php endif; ?>
    </div>

    <div class="card s2 anim-in">
        <div class="ws-panel-head" style="margin-bottom:var(--s2);">
            <h2 style="margin:0;">Authorized Conversation Review (Read-Only)</h2>
            <?php if ($conv): ?>
                <span class="st-tag st-<?= $conv['status'] === 'Closed' ? 'muted' : 'ok' ?>">
                    <span class="st-dot"></span><?= htmlspecialchars($conv['status']) ?>
                </span>
            <?php endif; ?>
        </div>
        <?php if (!$conv): ?>
            <p class="muted">No customer–rider conversation has been opened for this order.</p>
        <?php else: ?>
            <?php if ($conv['status'] === 'Closed'): ?>
                <p class="muted small" style="margin-bottom:8px;">
                    Closed <?= !empty($conv['closed_at']) ? date('M d, Y H:i', strtotime($conv['closed_at'])) : '' ?> — <?= htmlspecialchars((string) ($conv['closed_reason'] ?? '')) ?>
                </p>
            <?php endif; ?>
            <div class="chat-messages chat-messages-compact">
                <?php foreach ($convMessages as $m): ?>
                    <div class="chat-msg <?= ($m['sender_role'] ?? '') === 'System' ? 'sys' : (($m['sender_role'] ?? '') === 'Customer' ? 'theirs' : 'mine') ?>">
                        <div class="chat-msg-head">
                            <strong><?= htmlspecialchars($m['sender_name']) ?></strong>
                            <span><?= htmlspecialchars($m['sender_role']) ?> · <?= date('M d, H:i', strtotime($m['created_at'])) ?></span>
                        </div>
                        <div class="chat-msg-body"><?= nl2br(htmlspecialchars((string) $m['body'])) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($supportRequests)): ?>
            <hr style="border-color:var(--border);margin:14px 0;">
            <h3 style="font-size:14px;margin-bottom:8px;">Post-Closure Support / Dispute Requests (<?= count($supportRequests) ?>)</h3>
            <?php foreach ($supportRequests as $sr): ?>
                <div class="ws-subform" style="margin-bottom:10px;">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <strong><?= htmlspecialchars($sr['subject']) ?></strong>
                        <span class="st-tag st-warn"><?= htmlspecialchars($sr['status']) ?></span>
                    </div>
                    <p class="small muted" style="margin:4px 0 8px;"><?= htmlspecialchars($sr['description']) ?></p>
                    <form method="post" action="index.php?page=orders&action=reviewSupport" class="ws-quick-row">
                        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="support_id" value="<?= (int) $sr['support_id'] ?>">
                        <select name="status" class="f" style="max-width:150px;">
                            <?php foreach (['Open', 'Under Review', 'Resolved', 'Closed'] as $sOpt): ?>
                                <option value="<?= $sOpt ?>" <?= $sr['status'] === $sOpt ? 'selected' : '' ?>><?= $sOpt ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="admin_response" value="<?= htmlspecialchars((string) ($sr['admin_response'] ?? '')) ?>" placeholder="Admin resolution note...">
                        <button type="submit" class="btn sm">Update</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Rider Notes & Chronological Activity History -->
<div class="grid">
    <div class="card s2 anim-in">
        <h2>Rider &amp; Admin Update Notes</h2>
        <?php if (empty($order['notes'])): ?>
            <p class="muted">No additional notes recorded.</p>
        <?php else: ?>
            <ul class="ws-timeline">
                <?php foreach ($order['notes'] as $n): ?>
                    <li>
                        <div class="ws-tl-top">
                            <strong><?= htmlspecialchars($noteTypes[$n['note_type']] ?? 'Update') ?></strong>
                            <span class="muted"><?= htmlspecialchars($n['author_name']) ?> (<?= htmlspecialchars($n['author_role']) ?>) &middot; <?= date('M d, H:i', strtotime($n['created_at'])) ?></span>
                        </div>
                        <p><?= nl2br(htmlspecialchars($n['body'])) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="card s2 anim-in">
        <h2>Order Activity History</h2>
        <?php if (empty($order['events'])): ?>
            <p class="muted">No activity logged yet.</p>
        <?php else: ?>
            <ul class="ws-timeline">
                <?php foreach ($order['events'] as $ev): ?>
                    <li>
                        <div class="ws-tl-top">
                            <strong><?= htmlspecialchars($ev['order_status']) ?></strong>
                            <span class="muted"><?= htmlspecialchars($ev['actor_name']) ?> &middot; <?= date('M d, H:i', strtotime($ev['created_at'])) ?></span>
                        </div>
                        <p><?= htmlspecialchars($ev['summary']) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
