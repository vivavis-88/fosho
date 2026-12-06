<?php
$order = $order ?? [];
$messages = $messages ?? [];
$conv = $order['conversation'] ?? null;
$receipts = $order['receipts'] ?? [];
$supportRequests = $order['support_requests'] ?? [];
$isFinalized = in_array($order['status'] ?? '', ['Delivered', 'Cancelled'], true);
$isConvClosed = $conv && ($conv['status'] ?? '') === 'Closed';
$isConvActive = $conv && ($conv['status'] ?? '') === 'Active';
$wsUrl = (string) Config::get('MEMOLOG_WS_URL', '');

$pendingConfirmReceipt = null;
foreach ($receipts as $rec) {
    if (in_array($rec['receipt_type'], ['final', 'cancellation'], true) && empty($rec['confirmed_at'])) {
        $pendingConfirmReceipt = $rec;
        break;
    }
}
?>
<div class="portal-actions-bar">
    <a href="index.php?page=portal" class="btn alt sm">&larr; Back to My Orders</a>
    <span data-latest-receipt-cta>
        <?php if (!empty($receipts)): ?>
            <a href="index.php?page=receipts&action=view&id=<?= (int) $receipts[0]['receipt_id'] ?>" class="btn sm">
                View Latest <?= $receipts[0]['receipt_type'] === 'preliminary' ? 'Preliminary Summary' : ($receipts[0]['receipt_type'] === 'cancellation' ? 'Cancellation Summary' : 'Receipt') ?>
            </a>
        <?php endif; ?>
    </span>
</div>

<!-- Live Final Receipt / Cancellation Summary Confirmation Banner (auto-populates in real time when issued!) -->
<div data-receipt-confirm-wrap data-csrf="<?= htmlspecialchars($csrfToken) ?>" data-order-id="<?= (int) $order['order_id'] ?>">
<?php if ($pendingConfirmReceipt): ?>
<div class="alert-box warning receipt-confirm-banner">
    <div>
        <strong><?= $pendingConfirmReceipt['receipt_type'] === 'cancellation' ? 'Cancellation Summary Ready for Confirmation' : 'Order Delivered — Final Receipt Ready' ?></strong>
        <div class="small" style="margin-top:2px;">
            Document <strong class="mono"><?= htmlspecialchars($pendingConfirmReceipt['receipt_number']) ?></strong>
            (Total: <strong class="mono">&#8369;<?= number_format((float) $pendingConfirmReceipt['grand_total'], 2) ?></strong>).
            <?= $pendingConfirmReceipt['receipt_type'] === 'cancellation'
                ? 'Confirm to finalize cancellation and close the conversation.'
                : 'Click CONFIRM RECEIVED &amp; RECEIPT once you have received your order to finalize the transaction and close this conversation.' ?>
        </div>
    </div>
    <div class="btns">
        <a href="index.php?page=receipts&action=view&id=<?= (int) $pendingConfirmReceipt['receipt_id'] ?>" class="btn alt sm">Review Receipt</a>
        <form method="post" action="index.php?page=receipts&action=confirm" style="margin:0;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="receipt_id" value="<?= (int) $pendingConfirmReceipt['receipt_id'] ?>">
            <input type="hidden" name="return_to" value="index.php?page=portal&action=detail&id=<?= (int) $order['order_id'] ?>">
            <button type="submit" class="btn ok sm">
                <?= $pendingConfirmReceipt['receipt_type'] === 'cancellation' ? 'Confirm Cancellation Summary' : 'CONFIRM RECEIVED &amp; RECEIPT' ?>
            </button>
        </form>
    </div>
</div>
<?php endif; ?>
</div>

<!-- Desktop Side-by-Side Split: Order Summary & Receipt LEFT | Live Conversation RIGHT -->
<div class="order-chat-split anim-in">
    <div class="order-chat-left">
        <section class="card">
            <div class="card-h">
                <div>
                    <div class="ws-section-kicker">Order Summary</div>
                    <h2><?= htmlspecialchars($order['order_code']) ?></h2>
                    <div class="muted small">Submitted <?= date('M d, Y · g:i A', strtotime((string) $order['created_at'])) ?></div>
                </div>
                <span class="pill <?= $order['status'] === 'Delivered' ? 'pill-ok' : ($order['status'] === 'Cancelled' ? 'pill-muted' : 'pill-info') ?>" data-order-status-pill>
                    <?= htmlspecialchars($order['status']) ?>
                </span>
            </div>
            <div class="card-b">
                <div class="progress-track-sm" style="margin-bottom:14px;">
                    <div class="progress-fill-sm" data-order-progress-bar style="width:<?= (int) ($order['progress_percent'] ?? 10) ?>%"></div>
                </div>

                <div class="order-detail-grid">
                    <div class="od-box" data-order-rider-box>
                        <span class="od-label">Assigned Rider</span>
                        <?php if (!empty($order['rider_id'])): ?>
                            <strong><?= htmlspecialchars($order['rider_name']) ?></strong>
                            <small class="muted">Rider ID: <?= htmlspecialchars($order['rider_code'] ?: '—') ?></small>
                        <?php elseif ($order['assignment_status'] === 'pending_rider' && !empty($order['preferred_rider_name'])): ?>
                            <strong>Waiting for <?= htmlspecialchars($order['preferred_rider_name']) ?></strong>
                            <small class="muted">Opens to all available riders automatically if not accepted in time.</small>
                        <?php else: ?>
                            <strong>Matching Available Rider</strong>
                            <small class="muted">Open to all available riders in your area.</small>
                        <?php endif; ?>
                    </div>

                    <?php if (!$isFinalized): ?>
                    <div class="od-box" data-order-handoff-box>
                        <span class="od-label">Optional Verification Code</span>
                        <strong class="mono handoff-code-big"><?= htmlspecialchars((string) ($order['handoff_code'] ?? '—')) ?></strong>
                        <small class="muted">Optional — share only if requested upon handoff.</small>
                    </div>
                    <?php elseif ($order['status'] === 'Delivered' && empty($order['finalized_at'])): ?>
                    <div class="od-box">
                        <span class="od-label">Confirmation Status</span>
                        <strong class="txt-warn">Awaiting Your Confirmation</strong>
                        <small class="muted">Click CONFIRM RECEIVED &amp; RECEIPT above to finalize.</small>
                    </div>
                    <?php elseif (!empty($order['finalized_at'])): ?>
                    <div class="od-box">
                        <span class="od-label">Transaction Status</span>
                        <strong class="txt-ok">Finalized &amp; Archived</strong>
                        <small class="muted"><?= date('M d, Y g:i A', strtotime((string) $order['finalized_at'])) ?></small>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="ws-section" style="margin-top:12px;">
                    <div class="ws-section-head">
                        <h3>Your Request</h3>
                        <span class="muted small"><?= $order['payment_method'] === 'advance_payment' ? 'Advance Payment' : 'Cash on Delivery' ?></span>
                    </div>
                    <blockquote class="ws-original-note"><?= nl2br(htmlspecialchars((string) $order['original_note'])) ?></blockquote>
                    <?php if (!empty($order['additional_instructions'])): ?>
                        <div class="muted small" style="margin-top:4px;"><strong>Instructions:</strong> <?= htmlspecialchars($order['additional_instructions']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($order['max_spending_limit']) || (!empty($order['substitution_preference']) && $order['substitution_preference'] !== 'ask_first')): ?>
                        <div class="muted small" style="margin-top:4px;">
                            <?php if (!empty($order['max_spending_limit'])): ?>
                                <strong>Max Spending Limit:</strong> &#8369;<?= number_format((float) $order['max_spending_limit'], 2) ?>
                            <?php endif; ?>
                            <?php if (!empty($order['substitution_preference'])): ?>
                                <?= !empty($order['max_spending_limit']) ? ' &middot; ' : '' ?><strong>Substitutions:</strong> <?= htmlspecialchars(CustomerOrder::SUBSTITUTION_PREFERENCES[$order['substitution_preference']] ?? $order['substitution_preference']) ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="muted small" style="margin-top:6px;">
                        <strong>Delivery Address:</strong> <?= htmlspecialchars((string) $order['delivery_address']) ?>
                    </div>
                    <div class="txt-ok small" data-order-arrival-notice style="margin-top:6px;font-weight:600;display:<?= !empty($order['customer_arrived_at']) ? 'block' : 'none' ?>;">
                        <?php if (!empty($order['customer_arrived_at'])): ?>
                            Rider arrived at destination: <?= date('M d, Y g:i A', strtotime((string) $order['customer_arrived_at'])) ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($order['items'])): ?>
                <div class="ws-section ws-section-last">
                    <div class="ws-section-head">
                        <h3>Items (<span data-order-items-count><?= count($order['items']) ?></span>)</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="ws-clean-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Qty</th>
                                    <th>Status</th>
                                    <th class="n">Price</th>
                                </tr>
                            </thead>
                            <tbody data-order-items-tbody>
                                <?php foreach ($order['items'] as $it): ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($it['item_name']) ?></strong>
                                            <?php if (!empty($it['preferred_store'])): ?>
                                                <div class="muted small"><?= htmlspecialchars($it['preferred_store']) ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($it['substitute_note'])): ?>
                                                <div class="txt-warn small">Alternative: <?= htmlspecialchars($it['substitute_note']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="mono"><?= $it['quantity'] !== null ? htmlspecialchars(rtrim(rtrim((string) $it['quantity'], '0'), '.') . ' ' . ($it['unit'] ?? '')) : '—' ?></td>
                                        <td><span class="pill pill-muted"><?= htmlspecialchars($it['status']) ?></span></td>
                                        <td class="n mono">
                                            <?php if ($it['actual_price'] !== null): ?>
                                                &#8369;<?= number_format((float) $it['actual_price'], 2) ?>
                                                <?php if ($it['estimated_unit_price'] !== null && abs((float) $it['actual_price'] - (float) $it['estimated_unit_price']) > 0.009): ?>
                                                    <div class="muted small">Est. &#8369;<?= number_format((float) $it['estimated_unit_price'], 2) ?></div>
                                                <?php endif; ?>
                                            <?php elseif ($it['estimated_unit_price'] !== null): ?>
                                                <span class="muted">~&#8369;<?= number_format((float) $it['estimated_unit_price'], 2) ?></span>
                                            <?php else: ?>
                                                <span class="muted small"><em>Price to be confirmed</em></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Receipts & Summaries -->
        <section class="card">
            <div class="card-h"><h2>Receipts &amp; Summaries</h2></div>
            <div class="card-b" data-order-receipts-list>
                <?php if (empty($receipts)): ?>
                    <p class="muted small">No receipts generated yet.</p>
                <?php else: ?>
                    <div class="receipt-list-stack">
                        <?php foreach ($receipts as $rec): ?>
                            <div class="receipt-list-row">
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <strong class="mono"><?= htmlspecialchars($rec['receipt_number']) ?></strong>
                                        <span class="pill <?= $rec['receipt_type'] === 'final' ? 'pill-ok' : ($rec['receipt_type'] === 'cancellation' ? 'pill-warn' : 'pill-muted') ?>">
                                            <?= $rec['receipt_type'] === 'preliminary' ? 'Preliminary Summary' : ($rec['receipt_type'] === 'cancellation' ? 'Cancellation Summary' : 'Final Receipt v' . (int) $rec['version_no']) ?>
                                        </span>
                                        <?php if (!empty($rec['confirmed_at'])): ?>
                                            <span class="pill pill-info">Confirmed</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="muted small" style="margin-top:3px;">
                                        Issued <?= date('M d, Y g:i A', strtotime((string) $rec['issued_at'])) ?> &middot; Total: <span class="mono">&#8369;<?= number_format((float) $rec['grand_total'], 2) ?></span>
                                    </div>
                                </div>
                                <div class="btns">
                                    <a href="index.php?page=receipts&action=view&id=<?= (int) $rec['receipt_id'] ?>" class="btn alt sm">View / Print</a>
                                    <a href="index.php?page=receipts&action=pdf&id=<?= (int) $rec['receipt_id'] ?>" class="btn alt sm">PDF</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!$isFinalized): ?>
        <section class="card" data-cancel-order-section>
            <details class="ws-disclosure">
                <summary class="text-link small">Cancel This Order</summary>
                <form method="post" action="index.php?page=portal&action=cancelOrder" class="ws-subform"
                      data-confirm="Cancel this order and generate a Cancellation Summary?"
                      data-confirm-title="Cancel Order">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                    <div class="muted small" style="margin-bottom:8px;">Select a reason below or leave blank (optional):</div>
                    <div class="cancel-reason-grid">
                        <?php foreach (CustomerOrder::CUSTOMER_CANCEL_REASONS as $rIdx => $cReason): ?>
                            <label class="cancel-reason-pill">
                                <input type="radio" name="cancellation_reason_preset" value="<?= htmlspecialchars($cReason) ?>">
                                <span><?= htmlspecialchars($cReason) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="ws-quick-row" style="margin-top:10px;">
                        <input type="text" name="cancellation_reason" placeholder="Additional note (optional)">
                        <button type="submit" class="btn red sm">Cancel Order</button>
                    </div>
                </form>
            </details>
        </section>
        <?php endif; ?>

        <section class="card" id="supportSection" style="display:<?= ($isFinalized || $isConvClosed) ? 'block' : 'none' ?>;">
            <div class="card-h">
                <div>
                    <h2>Contact Administrator / Report an Issue</h2>
                    <div class="muted small">Closed order conversations remain archived as read-only. Submit receipt concerns, billing questions, refund requests, or delivery disputes to an Administrator.</div>
                </div>
            </div>
            <div class="card-b">
                <?php if (!empty($supportRequests)): ?>
                    <div class="support-history-list" style="margin-bottom:14px;">
                        <?php foreach ($supportRequests as $sr): ?>
                            <div class="support-ticket-row">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <strong><?= htmlspecialchars($sr['subject']) ?></strong>
                                    <span class="pill pill-info"><?= htmlspecialchars($sr['status']) ?></span>
                                </div>
                                <div class="small muted" style="margin-top:3px;"><?= htmlspecialchars($sr['description']) ?></div>
                                <?php if (!empty($sr['admin_response'])): ?>
                                    <div class="small" style="margin-top:6px;"><strong>Admin Response:</strong> <?= htmlspecialchars($sr['admin_response']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="index.php?page=portal&action=submitSupport">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                    <div class="row g-2" style="margin-bottom:10px;">
                        <div class="col-sm-5">
                            <div class="form-group">
                                <label for="supCat">Category</label>
                                <select id="supCat" name="category" class="f">
                                    <option value="missing_item">Missing / Wrong Item</option>
                                    <option value="receipt_correction">Receipt / Payment Correction</option>
                                    <option value="refund_request">Refund Follow-up</option>
                                    <option value="order_issue">Other Order Issue</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-7">
                            <div class="form-group">
                                <label for="supSubj">Subject *</label>
                                <input type="text" id="supSubj" name="subject" required placeholder="Brief summary of the issue">
                            </div>
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom:10px;">
                        <label for="supDesc">Details *</label>
                        <textarea id="supDesc" name="description" rows="2" required placeholder="Explain what happened so an Administrator can assist..."></textarea>
                    </div>
                    <button type="submit" class="btn alt sm">Submit Issue Report</button>
                </form>
            </div>
        </section>
    </div>

    <!-- RIGHT COLUMN: STICKY INDEPENDENTLY-SCROLLING REAL-TIME ORDER CONVERSATION -->
    <div class="order-chat-right">
        <section class="chat-panel"
                 data-chat-widget
                 data-order-id="<?= (int) $order['order_id'] ?>"
                 data-current-user-id="<?= (int) Session::userId() ?>"
                 data-current-role="Customer"
                 data-conv-status="<?= htmlspecialchars($conv['status'] ?? 'NotOpen') ?>"
                 data-last-id="<?= !empty($messages) ? (int) end($messages)['message_id'] : 0 ?>"
                 <?= $wsUrl !== '' ? 'data-ws-url="' . htmlspecialchars($wsUrl) . '"' : '' ?>>
            <div class="chat-panel-head">
                <div>
                    <h2>Conversation</h2>
                    <div class="muted small" data-chat-connection>
                        <?php if (!$conv): ?>
                            Opens automatically once a rider accepts your order
                        <?php elseif ($isConvClosed): ?>
                            Closed &amp; archived (read-only)
                        <?php else: ?>
                            Live messaging active
                        <?php endif; ?>
                    </div>
                </div>
                <span class="pill <?= !$conv ? 'pill-muted' : ($isConvClosed ? 'pill-muted' : 'pill-ok') ?>" data-chat-status-pill>
                    <?= !$conv ? 'Waiting' : htmlspecialchars($conv['status']) ?>
                </span>
            </div>

            <div class="chat-panel-body">
                <!-- Waiting placeholder: automatically hidden in real time upon rider acceptance -->
                <div class="chat-waiting-box" data-chat-waiting style="display:<?= !$conv ? 'block' : 'none' ?>;">
                    <p class="muted small">Your order conversation with your rider will open automatically as soon as an available rider accepts this order.</p>
                </div>

                <!-- Read-only closure notice -->
                <div class="chat-closed-banner" data-chat-closed-banner style="display:<?= $isConvClosed ? 'block' : 'none' ?>;">
                    <strong>Conversation Closed</strong>
                    <p data-chat-closed-reason><?= htmlspecialchars($conv['closed_reason'] ?? OrderConversation::CLOSED_NOTICE) ?></p>
                    <a href="#supportSection" class="btn alt sm">Report an Issue</a>
                </div>

                <!-- Independently scrolling message stream (also hosts in-stream Messenger typing bubble) -->
                <div class="chat-messages" data-chat-messages style="display:<?= $conv ? 'flex' : 'none' ?>;">
                    <?php foreach ($messages as $m):
                        $isMine = (int) $m['sender_user_id'] === (int) Session::userId();
                        $isSys = ($m['message_type'] ?? '') === 'system' || ($m['sender_role'] ?? '') === 'System';
                        $meta = is_array($m['meta']) ? $m['meta'] : [];
                        $isApprovalReq = in_array($m['message_type'] ?? '', ['substitution_request', 'price_change_request'], true);
                        $approvalState = $meta['approval_status'] ?? 'pending';
                    ?>
                        <div class="chat-msg <?= $isSys ? 'sys' : ($isMine ? 'mine' : 'theirs') ?>" data-msg-id="<?= (int) $m['message_id'] ?>">
                            <?php if (!$isSys): ?>
                                <div class="chat-msg-head">
                                    <strong><?= htmlspecialchars($m['sender_name']) ?></strong>
                                    <span><?= date('g:i A', strtotime((string) $m['created_at'])) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="chat-msg-body"><?= nl2br(htmlspecialchars((string) $m['body'])) ?></div>

                            <?php if ($isApprovalReq): ?>
                                <div class="chat-approval-box" data-approval-box="<?= (int) $m['message_id'] ?>">
                                    <?php if ($approvalState === 'pending' && !$isConvClosed): ?>
                                        <button type="button" class="btn ok sm" data-approve-msg="<?= (int) $m['message_id'] ?>" data-decision="approved">Approve</button>
                                        <button type="button" class="btn alt sm" data-approve-msg="<?= (int) $m['message_id'] ?>" data-decision="declined">Decline</button>
                                    <?php else: ?>
                                        <span class="pill <?= $approvalState === 'approved' ? 'pill-ok' : 'pill-warn' ?>">
                                            <?= ucfirst(htmlspecialchars($approvalState)) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($isMine && !$isSys): ?>
                                <div class="chat-msg-ticks"><?= !empty($m['read_at']) ? 'Read' : 'Delivered' ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Simplified Composer: ONLY message text input + Send button -->
                <?php if (!$isConvClosed): ?>
                <div class="chat-composer" data-chat-composer style="display:<?= $isConvActive ? 'flex' : 'none' ?>;">
                    <form class="chat-send-form" data-chat-form>
                        <input type="text" data-chat-input placeholder="Write a message..." autocomplete="off" required>
                        <button type="submit" class="btn sm">Send</button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
