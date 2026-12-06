<?php
function orderStatusTone(string $status): string {
    return match ($status) {
        'Delivered' => 'ok',
        'Cancelled' => 'bad',
        'Needs Attention' => 'warn',
        'Ready for Delivery', 'Out for Delivery' => 'accent',
        default => 'muted',
    };
}
function itemStatusTone(string $status): string {
    return match ($status) {
        'Collected', 'Substituted' => 'ok',
        'Unavailable', 'Cancelled' => 'bad',
        'Partial' => 'warn',
        default => 'muted',
    };
}
$area = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
$areaLabel = trim(($area['city'] ?? 'Cadiz City') . ', ' . ($area['province'] ?? 'Negros Occidental'), ', ');
$curAvail = $riderAvailability['availability_status'] ?? 'Unavailable';
$incoming = $incomingRequests ?? [];
$inboxItems = $inboxItems ?? [];
$inboxCounts = $inboxCounts ?? ['all' => 0, 'unread' => 0, 'active' => 0, 'archived' => 0];
$inboxFilter = (string) ($filters['inbox'] ?? 'all');
$activeOrder = $activeOrder ?? null;
$wsUrl = (string) Config::get('MEMOLOG_WS_URL', '');

$quickNotePresets = [
    ['type' => 'unavailable', 'label' => 'Item unavailable', 'text' => 'Requested item is currently unavailable at the store.'],
    ['type' => 'store_closed', 'label' => 'Store closed', 'text' => 'Selected store is closed right now.'],
    ['type' => 'substitute', 'label' => 'Alternative suggested', 'text' => 'Store offered an alternative product — awaiting confirmation.'],
    ['type' => 'partial_purchase', 'label' => 'Partial order collected', 'text' => 'Only part of the requested quantity was available and collected.'],
    ['type' => 'expense', 'label' => 'Additional expense', 'text' => 'Additional authorized expense incurred: '],
];
?>

<!-- 1. Compact Rider Availability & Quick Links Bar -->
<section class="card anim-in rider-avail-bar" style="margin-bottom:var(--s3);">
    <div class="rider-avail-inner">
        <div>
            <div class="ws-section-kicker" style="margin-bottom:2px;" data-i18n-text="My Availability">My Availability</div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="avail-dot <?= strtolower($curAvail) ?>"><?= htmlspecialchars($curAvail) ?></span>
                <span class="muted small">
                    <?= $curAvail === 'Available' ? 'Visible to customers for new requests' : ($curAvail === 'Busy' ? 'Focused on current orders' : 'Offline — not visible to customers') ?>
                </span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <form method="post" action="index.php?page=workspace&action=setAvailability" class="avail-switch-group">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="return_to" value="index.php?page=workspace<?= $openOrderId > 0 ? '&open=' . $openOrderId : '' ?>">
                <?php foreach (Rider::AVAILABILITY_STATUSES as $stOpt): ?>
                    <button type="submit" name="availability_status" value="<?= htmlspecialchars($stOpt) ?>"
                            class="btn <?= $curAvail === $stOpt ? '' : 'alt' ?> sm">
                        <?= htmlspecialchars($stOpt) ?>
                    </button>
                <?php endforeach; ?>
            </form>
            <a href="index.php?page=stores<?= $openOrderId > 0 ? '&order_id=' . $openOrderId : '' ?>" class="btn alt sm" data-i18n-text="Find Stores">Find Stores</a>
        </div>
    </div>
</section>

<!-- 2. Incoming Customer Order Requests Queue (Accept / Decline) -->
<?php if (!empty($incoming)): ?>
<section class="card anim-in incoming-alert-card" style="margin-bottom:var(--s4);">
    <div class="ws-panel-head" style="margin-bottom:var(--s3);">
        <div>
            <h2 style="margin:0;">Incoming Customer Requests (<?= count($incoming) ?>)</h2>
            <p class="muted small" style="margin-top:2px;">Accepting automatically loads the customer's items, delivery address, and live chat into your workspace.</p>
        </div>
    </div>
    <?php foreach ($incoming as $req): ?>
        <div class="incoming-req-row">
            <div class="incoming-req-info">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <strong><?= htmlspecialchars($req['order_code']) ?></strong>
                    <span>&middot; <?= htmlspecialchars($req['customer_name']) ?></span>
                    <span class="st-tag st-<?= $req['assignment_status'] === 'pending_rider' ? 'warn' : 'accent' ?>">
                        <span class="st-dot"></span><?= $req['assignment_status'] === 'pending_rider' ? 'Preferred Request' : 'Open Pool' ?>
                    </span>
                </div>
                <p style="margin:4px 0;font-size:13px;"><?= htmlspecialchars(mb_strimwidth((string) $req['original_note'], 0, 140, '…')) ?></p>
                <div class="muted small">
                    Area: <?= htmlspecialchars($req['delivery_area_summary'] ?: $req['delivery_address']) ?>
                    &middot; Items: <?= (int) $req['item_count'] ?>
                    &middot; <?= $req['payment_method'] === 'advance_payment' ? 'Advance Payment' : 'Cash on Delivery' ?>
                </div>
            </div>
            <div class="incoming-req-actions">
                <form method="post" action="index.php?page=workspace&action=acceptRequest" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $req['order_id'] ?>">
                    <button type="submit" class="btn ok sm">Accept Order</button>
                </form>
                <form method="post" action="index.php?page=workspace&action=declineRequest" style="margin:0;"
                      data-confirm="Decline this customer request and release it to other available riders?"
                      data-confirm-title="Decline Request">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $req['order_id'] ?>">
                    <input type="hidden" name="decline_reason" value="Currently unable to take this request">
                    <button type="submit" class="btn alt sm">Decline</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<!-- 3. Gmail-Style Order & Conversation Inbox (Grouped One Row per Order) -->
<section class="card inbox-card anim-in">
    <div class="inbox-head">
        <div class="inbox-head-top">
            <h2 data-i18n-text="Inbox">Inbox</h2>
            <form method="get" action="index.php" class="d-flex align-items-center gap-2 flex-wrap" style="margin:0;">
                <input type="hidden" name="page" value="workspace">
                <input type="hidden" name="inbox" value="<?= htmlspecialchars($inboxFilter) ?>">
                <input type="text" name="q" value="<?= htmlspecialchars($filters['q'] ?? '') ?>"
                       placeholder="Search customer or order ref..." style="width:210px;height:32px;padding:0 10px;font-size:12.5px;">
                <button type="submit" class="btn alt sm" data-i18n-text="Search">Search</button>
                <?php if (!empty($filters['q']) || !empty($filters['status'])): ?>
                    <a href="index.php?page=workspace" class="text-link small" data-i18n-text="Clear">Clear</a>
                <?php endif; ?>
            </form>
        </div>
        <div class="inbox-filters" role="tablist" aria-label="Inbox filters">
            <?php
            $filterTabs = [
                'all' => ['label' => 'All', 'count' => (int) $inboxCounts['all']],
                'unread' => ['label' => 'Unread', 'count' => (int) $inboxCounts['unread']],
                'active' => ['label' => 'Active Orders', 'count' => (int) $inboxCounts['active']],
                'archived' => ['label' => 'Archived', 'count' => (int) $inboxCounts['archived']],
            ];
            foreach ($filterTabs as $fKey => $fMeta):
                $isActiveTab = ($inboxFilter === $fKey);
            ?>
                <a href="index.php?page=workspace&inbox=<?= htmlspecialchars($fKey) ?><?= !empty($filters['q']) ? '&q=' . urlencode($filters['q']) : '' ?>"
                   class="inbox-filter-pill <?= $isActiveTab ? 'is-active' : '' ?>" role="tab" aria-selected="<?= $isActiveTab ? 'true' : 'false' ?>">
                    <span data-i18n-text="<?= htmlspecialchars($fMeta['label']) ?>"><?= htmlspecialchars($fMeta['label']) ?></span>
                    <?php if ($fMeta['count'] > 0): ?>
                        <span class="inbox-filter-count"><?= $fMeta['count'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
            <span class="muted small" style="margin-left:auto;align-self:center;">Archived &amp; closed chats auto-clear after 7 days</span>
        </div>
    </div>

    <div class="inbox-list">
        <?php if (empty($inboxItems)): ?>
            <div class="ws-empty">
                <p>No conversations in this inbox view.</p>
                <p class="muted small">Accepted customer orders appear here automatically. Archived or closed threads auto-clear after 7 days.</p>
            </div>
        <?php else: ?>
            <?php
            foreach ($inboxItems as $row):
                $rid = (int) $row['order_id'];
                $isSel = ($openOrderId === $rid);
                $unread = (int) ($row['unread_count'] ?? 0);
                $isArch = !empty($row['is_user_archived']);
                $ts = !empty($row['last_message_at']) ? date('g:i A', strtotime((string) $row['last_message_at'])) : '';
                if (!empty($row['last_message_at']) && date('Y-m-d', strtotime((string) $row['last_message_at'])) !== date('Y-m-d')) {
                    $ts = date('M d', strtotime((string) $row['last_message_at']));
                }
            ?>
                <div class="inbox-row-wrap <?= $isSel ? 'is-selected' : '' ?> <?= $unread > 0 ? 'is-unread' : '' ?>">
                    <a href="index.php?page=workspace&inbox=<?= htmlspecialchars($inboxFilter) ?>&open=<?= $rid ?>#activeOrderSplit"
                       class="inbox-row-link">
                        <span class="inbox-avatar" aria-hidden="true"><?= htmlspecialchars($row['counterparty_initials']) ?></span>
                        <div class="inbox-row-main">
                            <div class="inbox-title-line">
                                <span class="inbox-title"><?= htmlspecialchars($row['customer_name']) ?></span>
                                <span class="inbox-code mono">&middot; <?= htmlspecialchars($row['order_code']) ?></span>
                                <span class="st-tag st-<?= orderStatusTone((string) $row['order_status']) ?>" style="font-size:11px;">
                                    <span class="st-dot"></span><?= htmlspecialchars($row['order_status']) ?>
                                </span>
                            </div>
                            <p class="inbox-preview"><?= htmlspecialchars((string) $row['last_message_preview']) ?></p>
                        </div>
                        <div class="inbox-row-right">
                            <?php if ($unread > 0): ?>
                                <span class="inbox-new-badge"><?= $unread === 1 ? 'New' : ($unread . ' new') ?></span>
                            <?php else: ?>
                                <span class="inbox-time"><?= htmlspecialchars($ts) ?></span>
                            <?php endif; ?>
                            <?php if (($row['conversation_status'] ?? '') === 'Closed'): ?>
                                <span class="muted" style="font-size:10.5px;">Closed</span>
                            <?php endif; ?>
                        </div>
                    </a>
                    <div class="inbox-row-tools">
                        <form method="post" action="index.php?page=messages&action=inboxAction" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $rid ?>">
                            <input type="hidden" name="inbox_op" value="<?= $isArch ? 'unarchive' : 'archive' ?>">
                            <input type="hidden" name="return_to" value="index.php?page=workspace&inbox=<?= htmlspecialchars($inboxFilter) ?>">
                            <button type="submit" class="inbox-tool-btn" title="<?= $isArch ? 'Restore to Inbox' : 'Archive conversation' ?>"><?= $isArch ? 'Restore' : 'Archive' ?></button>
                        </form>
                        <form method="post" action="index.php?page=messages&action=inboxAction" style="margin:0;"
                              data-confirm="Remove this conversation from your Inbox? Delivery and earnings history remain saved."
                              data-confirm-title="Remove Conversation">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $rid ?>">
                            <input type="hidden" name="inbox_op" value="delete">
                            <input type="hidden" name="return_to" value="index.php?page=workspace&inbox=<?= htmlspecialchars($inboxFilter) ?>">
                            <button type="submit" class="inbox-tool-btn is-danger" title="Remove from Inbox">Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<!-- 4. Active Order Split View (Desktop: Order Details & Receipt LEFT | Live Conversation RIGHT) -->
<?php if ($activeOrder !== null):
    $order = $activeOrder;
    $oid = (int) $order['order_id'];
    $items = $order['items'] ?? [];
    $stops = $order['stops'] ?? [];
    $notes = $order['notes'] ?? [];
    $expenses = $order['expenses'] ?? [];
    $events = $order['events'] ?? [];
    $fin = $order['financials'] ?? [];
    $addrDetail = $order['address_detail'] ?? null;
    $privacyStatus = (string) ($order['address_privacy_status'] ?? 'active');
    $tone = orderStatusTone((string) $order['status']);
    $prog = CustomerOrder::summarizeProgress($items, $stops);
    $unassignedItems = array_values(array_filter($items, fn(array $i): bool => empty($i['stop_id']) && $i['status'] !== 'Cancelled'));
    $isFinalized = in_array($order['status'], ['Delivered', 'Cancelled'], true);
    $ordConv = $order['conversation'] ?? null;
    $ordMsgs = $order['messages'] ?? [];
    $ordConvClosed = $ordConv && ($ordConv['status'] ?? '') === 'Closed';
    $ordReceipts = $order['receipts'] ?? [];

    $firstStoreQuery = '';
    foreach ($unassignedItems as $ui) {
        if (!empty($ui['preferred_store'])) { $firstStoreQuery = (string) $ui['preferred_store']; break; }
        if (!empty($ui['suggested_category']) && $ui['suggested_category'] !== 'Other') { $firstStoreQuery = (string) $ui['suggested_category']; }
    }
    $hasFinalRec = false;
    foreach ($ordReceipts as $or) {
        if ($or['receipt_type'] === 'final') { $hasFinalRec = true; break; }
    }
    $calcGrand = round((float) ($fin['customer_purchase_amount'] ?? 0) + (float) ($fin['delivery_fee'] ?? 0) + (float) ($fin['rider_errand_expenses'] ?? 0), 2);
?>
<div class="order-chat-split anim-in" id="activeOrderSplit"
     data-tile-url="<?= htmlspecialchars($tileUrl) ?>"
     data-tile-attr="<?= htmlspecialchars($tileAttribution) ?>"
     data-default-lat="<?= htmlspecialchars((string) $defaultLat) ?>"
     data-default-lng="<?= htmlspecialchars((string) $defaultLng) ?>"
     data-service-area="<?= htmlspecialchars($areaLabel) ?>">

    <!-- LEFT COLUMN: ORDER SUMMARY, ITEMS, STORE STOPS & RECEIPT ACTIONS -->
    <div class="order-chat-left">
        <!-- Order Header & Customer Request -->
        <section class="card">
            <div class="card-h">
                <div>
                    <div class="ws-section-kicker">Active Order &middot; <?= htmlspecialchars($order['order_code']) ?></div>
                    <h2><?= htmlspecialchars($order['customer_name']) ?></h2>
                    <div class="muted small">
                        <?php if (!empty($order['customer_contact']) && $order['customer_contact'] !== 'Not provided'): ?>
                            <?= htmlspecialchars($order['customer_contact']) ?> &middot;
                        <?php endif; ?>
                        Submitted <?= date('M d, Y g:i A', strtotime((string) $order['created_at'])) ?>
                        &middot; <?= $order['payment_method'] === 'advance_payment' ? 'Advance Payment' : 'COD' ?>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="st-tag st-<?= $tone ?>">
                        <span class="st-dot"></span><?= htmlspecialchars($order['status']) ?>
                    </span>
                    <a href="index.php?page=workspace&inbox=<?= htmlspecialchars($inboxFilter) ?>" class="btn alt sm" title="Close order panel">&times; Close</a>
                </div>
            </div>

            <div class="card-b">
                <!-- Original Request (Preserved Verbatim) -->
                <div class="ws-section" style="padding-top:0;">
                    <div class="ws-section-head">
                        <h3 data-i18n-text="Original Customer Request">Customer Request</h3>
                        <span class="muted small"><?= $order['payment_method'] === 'advance_payment' ? 'Advance Payment' : 'Cash on Delivery' ?></span>
                    </div>
                    <blockquote class="ws-original-note"><?= nl2br(htmlspecialchars((string) $order['original_note'])) ?></blockquote>
                    <?php if (!empty($order['additional_instructions'])): ?>
                        <p class="ws-instr-line"><strong>Instructions:</strong> <?= htmlspecialchars($order['additional_instructions']) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($order['max_spending_limit']) || (!empty($order['substitution_preference']) && $order['substitution_preference'] !== 'ask_first')): ?>
                        <p class="muted small" style="margin:6px 0 0;">
                            <?php if (!empty($order['max_spending_limit'])): ?>
                                <strong>Max Budget:</strong> &#8369;<?= number_format((float) $order['max_spending_limit'], 2) ?>
                            <?php endif; ?>
                            <?php if (!empty($order['substitution_preference'])): ?>
                                <?= !empty($order['max_spending_limit']) ? ' &middot; ' : '' ?><strong>Substitutions:</strong> <?= htmlspecialchars(CustomerOrder::SUBSTITUTION_PREFERENCES[$order['substitution_preference']] ?? $order['substitution_preference']) ?>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Delivery Destination -->
                <div class="ws-section">
                    <div class="ws-section-head">
                        <h3 data-i18n-text="Delivery Destination">Delivery Address</h3>
                        <?php if ($privacyStatus === 'active' && $order['delivery_lat'] !== null && $order['delivery_lng'] !== null): ?>
                            <a href="https://www.openstreetmap.org/?mlat=<?= urlencode((string) $order['delivery_lat']) ?>&mlon=<?= urlencode((string) $order['delivery_lng']) ?>#map=16/<?= urlencode((string) $order['delivery_lat']) ?>/<?= urlencode((string) $order['delivery_lng']) ?>"
                               target="_blank" rel="noopener noreferrer" class="text-link small">Open Map &nearr;</a>
                        <?php endif; ?>
                    </div>
                    <p style="font-size:13.5px;margin:0;"><?= htmlspecialchars((string) $order['delivery_address']) ?></p>
                    <?php if ($privacyStatus === 'active' && !empty($addrDetail['landmarks_directions'])): ?>
                        <p class="muted small" style="margin-top:4px;"><strong>Landmarks:</strong> <?= htmlspecialchars($addrDetail['landmarks_directions']) ?></p>
                    <?php endif; ?>
                </div>

                <!-- Simplified Items & Purchase Costs (Zero redundant stop/store clutter) -->
                <div class="ws-section">
                    <div class="ws-section-head">
                        <h3>Items &amp; Costs <span class="muted small" style="font-weight:400;">(<?= count($items) ?>)</span></h3>
                        <?php if (!$isFinalized): ?>
                            <a href="index.php?page=stores&order_id=<?= $oid ?><?= $firstStoreQuery !== '' ? '&q=' . urlencode($firstStoreQuery) : '' ?>" class="btn alt sm">Find Store on Map &rarr;</a>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($items)): ?>
                        <?php if (!$isFinalized): ?>
                            <form method="post" action="index.php?page=workspace&action=quickSaveItems" class="ws-simple-items-form">
                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="order_id" value="<?= $oid ?>">
                                <div class="ws-simple-items-list">
                                    <?php foreach ($items as $it): $iid = (int) $it['item_id']; ?>
                                        <div class="ws-simple-item-row">
                                            <div class="ws-simple-item-info">
                                                <strong>
                                                    <?php if ($it['quantity'] !== null): ?><span class="mono"><?= rtrim(rtrim((string) $it['quantity'], '0'), '.') ?> <?= htmlspecialchars((string) ($it['unit'] ?? '')) ?></span> &times; <?php endif; ?>
                                                    <?= htmlspecialchars($it['item_name']) ?>
                                                </strong>
                                                <?php if (!empty($it['preferred_store'])): ?>
                                                    <div class="muted small">Store: <?= htmlspecialchars($it['preferred_store']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="ws-simple-item-controls">
                                                <input type="number" step="0.01" min="0"
                                                       name="item_price[<?= $iid ?>]"
                                                       value="<?= htmlspecialchars((string) ($it['actual_price'] ?? '')) ?>"
                                                       placeholder="&#8369; Unit Price"
                                                       aria-label="Actual unit price for <?= htmlspecialchars($it['item_name']) ?>">
                                                <select name="item_status[<?= $iid ?>]" class="f" aria-label="Status">
                                                    <?php foreach (['Pending', 'Collected', 'Unavailable', 'Substituted'] as $ist): ?>
                                                        <option value="<?= $ist ?>" <?= ($it['status'] === $ist) ? 'selected' : '' ?>><?= $ist ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="btns" style="margin-top:10px;">
                                    <button type="submit" class="btn alt sm">Save Item Prices</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <ul class="ws-stop-items">
                                <?php foreach ($items as $it): ?>
                                    <li>
                                        <span>
                                            <?php if ($it['quantity'] !== null): ?><strong class="mono"><?= rtrim(rtrim((string) $it['quantity'], '0'), '.') ?></strong> <?= htmlspecialchars((string) ($it['unit'] ?? '')) ?><?php endif; ?>
                                            <strong><?= htmlspecialchars($it['item_name']) ?></strong>
                                            <?php if ($it['actual_price'] !== null): ?>
                                                <span class="mono small muted">(&#8369;<?= number_format((float) $it['actual_price'], 2) ?>)</span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="st-tag st-<?= itemStatusTone((string) $it['status']) ?>"><span class="st-dot"></span><?= htmlspecialchars($it['status']) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="muted small">Fulfill directly from the customer's written request above.</p>
                    <?php endif; ?>
                </div>

                <!-- Simplified One-Way Delivery Completion & Receipt -->
                <div class="ws-section ws-section-last">
                    <div class="ws-section-head">
                        <h3>Summary &amp; Completion</h3>
                        <?php if (!empty($order['delivery_tracking_code'])): ?>
                            <a href="index.php?page=deliveries&action=detail&id=<?= (int) $order['delivery_id'] ?>" class="text-link small mono">
                                <?= htmlspecialchars($order['delivery_tracking_code']) ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="ws-fin-strip" style="padding-top:4px;margin-bottom:12px;">
                        <div>
                            <span class="muted">Purchases</span>
                            <strong class="mono">&#8369;<?= number_format((float) ($fin['customer_purchase_amount'] ?? 0), 2) ?></strong>
                        </div>
                        <div>
                            <span class="muted">Delivery Fee</span>
                            <strong class="mono">&#8369;<?= number_format((float) ($fin['delivery_fee'] ?? 0), 2) ?></strong>
                        </div>
                        <div>
                            <span class="muted">Expenses</span>
                            <strong class="mono">&#8369;<?= number_format((float) ($fin['rider_errand_expenses'] ?? 0), 2) ?></strong>
                        </div>
                        <div>
                            <span class="muted">Total</span>
                            <strong class="mono">&#8369;<?= number_format($calcGrand, 2) ?></strong>
                        </div>
                    </div>

                    <?php if (!empty($ordReceipts)): ?>
                        <div class="ws-receipt-strip" style="margin-bottom:12px;">
                            <?php foreach ($ordReceipts as $rec): ?>
                                <a href="index.php?page=receipts&action=view&id=<?= (int) $rec['receipt_id'] ?>" class="btn alt sm">
                                    <?= htmlspecialchars($rec['receipt_number']) ?> (<?= ucfirst($rec['receipt_type']) ?>)
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($order['status'] === 'Delivered'): ?>
                        <?php if (!empty($order['finalized_at']) || !empty($order['receipt_confirmed_at'])): ?>
                            <div class="alert-box success" style="margin-bottom:10px;">
                                <span><strong>Transaction Finalized</strong> — Customer confirmed receipt. Conversation is archived as read-only.</span>
                            </div>
                        <?php else: ?>
                            <div class="alert-box warning" style="margin-bottom:10px;">
                                <span><strong>Delivered — Awaiting Customer Confirmation.</strong> Final receipt has been sent. The transaction finalizes once the customer clicks <strong>CONFIRM RECEIVED &amp; RECEIPT</strong>.</span>
                            </div>
                        <?php endif; ?>

                        <?php if (!$hasFinalRec): ?>
                            <form method="post" action="index.php?page=receipts&action=issueFinal" style="margin-bottom:8px;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="order_id" value="<?= $oid ?>">
                                <input type="hidden" name="payment_method" value="<?= htmlspecialchars((string) ($order['payment_method'] ?? 'cash_on_delivery')) ?>">
                                <button type="submit" class="btn ok sm">Generate Final Receipt</button>
                            </form>
                        <?php endif; ?>
                    <?php elseif ($order['status'] === 'Cancelled'): ?>
                        <p class="txt-bad small">Order cancelled.<?= !empty($order['cancellation_reason']) ? ' Reason: ' . htmlspecialchars($order['cancellation_reason']) : '' ?></p>
                    <?php else: ?>
                        <!-- ONE CLEAR PRIMARY ACTION: MARK DELIVERED (Auto-generates Final Receipt & notifies customer!) -->
                        <form method="post" action="index.php?page=workspace&action=markDelivered" class="ws-mark-delivered-box">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $oid ?>">
                            <input type="hidden" name="payment_method" value="<?= htmlspecialchars((string) ($order['payment_method'] ?? 'cash_on_delivery')) ?>">

                            <div class="btns" style="align-items:center;">
                                <button type="submit" class="btn ok" style="flex:1 1 200px;min-height:44px;font-size:14px;"
                                        data-confirm="Mark this order Delivered and automatically send the Final Receipt to the customer?">
                                    Mark Delivered
                                </button>
                            </div>

                            <details class="ws-disclosure" style="margin-top:8px;">
                                <summary class="muted small">Optional: Cash tendered, discount, or verification code</summary>
                                <div class="ws-subform form-grid">
                                    <div class="form-group">
                                        <label>Cash Received (COD, Optional)</label>
                                        <input type="number" step="0.01" min="0" name="cash_received" placeholder="<?= number_format($calcGrand, 2, '.', '') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label>Optional 6-Digit Code</label>
                                        <input type="text" name="handoff_code" maxlength="12" placeholder="Optional" autocomplete="off">
                                    </div>
                                    <div class="form-group">
                                        <label>Discount (PHP, Optional)</label>
                                        <input type="number" step="0.01" min="0" name="discount_amount" value="0.00">
                                    </div>
                                    <div class="form-group">
                                        <label>Delivery Note (Optional)</label>
                                        <input type="text" name="handoff_note" placeholder="e.g. Left at front gate">
                                    </div>
                                </div>
                            </details>
                        </form>

                        <!-- Secondary Tools tucked neatly away -->
                        <div class="ws-inline-tools" style="margin-top:12px;">
                            <details class="ws-disclosure">
                                <summary class="text-link small">+ Add Item</summary>
                                <form method="post" action="index.php?page=workspace&action=addItem" class="ws-subform">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                    <div class="form-grid">
                                        <div class="form-group"><label>Product Name *</label><input type="text" name="item_name" required></div>
                                        <div class="form-group"><label>Quantity</label><input type="number" step="0.01" min="0.01" name="quantity" value="1"></div>
                                    </div>
                                    <div class="btns" style="margin-top:10px;"><button type="submit" class="btn sm">Add Item</button></div>
                                </form>
                            </details>

                            <details class="ws-disclosure">
                                <summary class="text-link small">+ Expense</summary>
                                <form method="post" action="index.php?page=workspace&action=addExpense" class="ws-subform">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                    <div class="form-grid">
                                        <div class="form-group">
                                            <label>Category</label>
                                            <select name="expense_type" class="f">
                                                <?php foreach ($expenseTypes as $ek => $el): ?>
                                                    <option value="<?= htmlspecialchars($ek) ?>"><?= htmlspecialchars($el) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-group"><label>Amount (PHP) *</label><input type="number" step="0.01" min="0" name="amount" required></div>
                                        <div class="form-group full"><label>Description *</label><input type="text" name="description" required></div>
                                    </div>
                                    <div class="btns" style="margin-top:10px;"><button type="submit" class="btn sm">Save Expense</button></div>
                                </form>
                            </details>

                            <details class="ws-disclosure">
                                <summary class="text-link small">Cancel Order</summary>
                                <form method="post" action="index.php?page=workspace&action=cancelOrder" class="ws-subform"
                                      data-confirm="Cancel this order and issue a Cancellation Summary?"
                                      data-confirm-title="Cancel Order">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                    <div class="muted small" style="margin-bottom:8px;">Select a reason or leave blank (optional):</div>
                                    <div class="cancel-reason-grid">
                                        <?php foreach (CustomerOrder::RIDER_CANCEL_REASONS as $rReason): ?>
                                            <label class="cancel-reason-pill">
                                                <input type="radio" name="cancellation_reason_preset" value="<?= htmlspecialchars($rReason) ?>">
                                                <span><?= htmlspecialchars($rReason) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="ws-quick-row" style="margin-top:8px;">
                                        <input type="text" name="cancellation_reason" placeholder="Additional note (optional)">
                                        <button type="submit" class="btn red sm">Cancel Order</button>
                                    </div>
                                </form>
                            </details>

                            <details class="ws-disclosure">
                                <summary class="text-link small">History (<?= count($events) ?>)</summary>
                                <ul class="ws-timeline ws-subform">
                                    <?php foreach ($events as $ev): ?>
                                        <li>
                                            <div class="ws-tl-top">
                                                <strong><?= htmlspecialchars($ev['order_status']) ?></strong>
                                                <span class="muted"><?= htmlspecialchars($ev['actor_name']) ?> &middot; <?= date('M d, H:i', strtotime((string) $ev['created_at'])) ?></span>
                                            </div>
                                            <p><?= htmlspecialchars((string) $ev['summary']) ?></p>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

    <!-- RIGHT COLUMN: REAL-TIME ORDER CONVERSATION (BESIDE ORDER DETAILS ON DESKTOP) -->
    <div class="order-chat-right">
        <section class="chat-panel"
                 data-chat-widget
                 data-order-id="<?= $oid ?>"
                 data-current-user-id="<?= (int) Session::userId() ?>"
                 data-current-role="Rider"
                 data-conv-status="<?= htmlspecialchars($ordConv['status'] ?? 'NotOpen') ?>"
                 data-last-id="<?= !empty($ordMsgs) ? (int) end($ordMsgs)['message_id'] : 0 ?>"
                 <?= $wsUrl !== '' ? 'data-ws-url="' . htmlspecialchars($wsUrl) . '"' : '' ?>>
            <div class="chat-panel-head">
                <div>
                    <h2>Conversation</h2>
                    <div class="muted small" data-chat-connection>
                        <?php if (!$ordConv): ?>
                            Order communication unavailable
                        <?php elseif ($ordConvClosed): ?>
                            Closed &amp; archived (read-only)
                        <?php else: ?>
                            <?= htmlspecialchars($order['customer_name']) ?> &middot; <?= htmlspecialchars($order['order_code']) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <span class="pill <?= !$ordConv ? 'pill-muted' : ($ordConvClosed ? 'pill-muted' : 'pill-ok') ?>" data-chat-status-pill>
                    <?= !$ordConv ? 'Waiting' : htmlspecialchars($ordConv['status']) ?>
                </span>
            </div>

            <div class="chat-panel-body">
                <?php if (!$ordConv): ?>
                    <div class="chat-waiting-box">
                        <p class="muted small">Order conversation opens automatically when a customer order is accepted.</p>
                    </div>
                <?php else: ?>
                    <div class="chat-closed-banner" data-chat-closed-banner style="display:<?= $ordConvClosed ? 'block' : 'none' ?>;">
                        <strong>Conversation Closed</strong>
                        <p data-chat-closed-reason><?= htmlspecialchars($ordConv['closed_reason'] ?: OrderConversation::CLOSED_NOTICE) ?></p>
                    </div>

                    <div class="chat-messages" data-chat-messages>
                        <?php foreach ($ordMsgs as $m):
                            $isMine = (int) $m['sender_user_id'] === (int) Session::userId();
                            $isSys = ($m['message_type'] ?? '') === 'system' || ($m['sender_role'] ?? '') === 'System';
                            $mMeta = is_array($m['meta']) ? $m['meta'] : [];
                        ?>
                            <div class="chat-msg <?= $isSys ? 'sys' : ($isMine ? 'mine' : 'theirs') ?>" data-msg-id="<?= (int) $m['message_id'] ?>">
                                <?php if (!$isSys): ?>
                                    <div class="chat-msg-head">
                                        <strong><?= htmlspecialchars($m['sender_name']) ?></strong>
                                        <span><?= date('g:i A', strtotime((string) $m['created_at'])) ?></span>
                                    </div>
                                <?php endif; ?>
                                <div class="chat-msg-body"><?= nl2br(htmlspecialchars((string) $m['body'])) ?></div>
                                <?php if (!empty($mMeta['attachment']['url'])): ?>
                                    <div class="chat-attachment-wrap">
                                        <a href="<?= htmlspecialchars((string) $mMeta['attachment']['url']) ?>" target="_blank" rel="noopener">
                                            <img src="<?= htmlspecialchars((string) $mMeta['attachment']['url']) ?>" alt="<?= htmlspecialchars((string) ($mMeta['attachment']['original_name'] ?? 'Attachment')) ?>" class="chat-attachment-thumb">
                                        </a>
                                    </div>
                                <?php endif; ?>
                                <?php if (in_array($m['message_type'] ?? '', ['substitution_request', 'price_change_request'], true)): ?>
                                    <div class="small" style="margin-top:4px;opacity:.85;">
                                        Approval: <strong><?= ucfirst(htmlspecialchars((string) ($mMeta['approval_status'] ?? 'pending'))) ?></strong>
                                    </div>
                                <?php endif; ?>
                                <?php if ($isMine && !$isSys): ?>
                                    <div class="chat-msg-ticks"><?= !empty($m['read_at']) ? 'Read' : 'Delivered' ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if (!$ordConvClosed): ?>
                    <div class="chat-composer" data-chat-composer>
                        <form class="chat-send-form" data-chat-form>
                            <input type="text" data-chat-input placeholder="Write a message..." autocomplete="off" required>
                            <button type="submit" class="btn sm">Send</button>
                        </form>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
<?php endif; ?>
