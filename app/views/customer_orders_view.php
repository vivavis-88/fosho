<?php
$activeOrders = $activeOrders ?? [];
$pastOrders = $pastOrders ?? [];
$inboxItems = $inboxItems ?? [];
$inboxFilter = (string) ($inboxFilter ?? 'all');
$notifications = $notifications ?? [];
?>
<div class="portal-actions-bar">
    <a href="index.php?page=portal&action=create" class="btn">
        <svg class="i-xs" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span data-i18n-text="New Order">New Order</span>
    </a>
    <a href="index.php?page=portal&action=profile" class="btn alt">
        <span data-i18n-text="Profile & Addresses">Profile &amp; Addresses</span>
    </a>
</div>

<?php if (!empty($notifications)): ?>
<section class="card portal-notif-card anim-in">
    <div class="card-h">
        <h2>Notifications (<?= count($notifications) ?>)</h2>
        <form method="post" action="index.php?page=portal&action=markNotificationsRead" style="margin:0;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="return_to" value="index.php?page=portal">
            <button type="submit" class="btn alt sm">Mark all read</button>
        </form>
    </div>
    <div class="portal-notif-list">
        <?php foreach ($notifications as $n): ?>
            <a class="portal-notif-row" href="<?= htmlspecialchars($n['link_url'] ?: 'index.php?page=portal') ?>">
                <div>
                    <strong><?= htmlspecialchars($n['title']) ?></strong>
                    <div class="muted small"><?= htmlspecialchars($n['body']) ?></div>
                </div>
                <span class="muted small nowrap"><?= date('M d, g:i A', strtotime((string) $n['created_at'])) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- Gmail-Style Order Conversation Inbox -->
<?php if (!empty($inboxItems) || $inboxFilter !== 'all'): ?>
<section class="card inbox-card anim-in">
    <div class="inbox-head">
        <div class="inbox-head-top">
            <h2 data-i18n-text="Inbox">Inbox</h2>
            <span class="muted small">Order-specific rider conversations &middot; Archived &amp; closed chats auto-clear after 7 days</span>
        </div>
        <div class="inbox-filters" role="tablist">
            <?php foreach (['all' => 'All', 'unread' => 'Unread', 'active' => 'Active Orders', 'archived' => 'Archived'] as $fKey => $fLbl): ?>
                <a href="index.php?page=portal&inbox=<?= htmlspecialchars($fKey) ?>"
                   class="inbox-filter-pill <?= $inboxFilter === $fKey ? 'is-active' : '' ?>" role="tab">
                    <span data-i18n-text="<?= htmlspecialchars($fLbl) ?>"><?= htmlspecialchars($fLbl) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="inbox-list">
        <?php if (empty($inboxItems)): ?>
            <div class="ws-empty"><p class="muted small">No conversations match this filter.</p></div>
        <?php else: ?>
            <?php foreach ($inboxItems as $row):
                $oid = (int) $row['order_id'];
                $unread = (int) ($row['unread_count'] ?? 0);
                $isArch = !empty($row['is_user_archived']);
                $ts = !empty($row['last_message_at']) ? date('g:i A', strtotime((string) $row['last_message_at'])) : '';
                if (!empty($row['last_message_at']) && date('Y-m-d', strtotime((string) $row['last_message_at'])) !== date('Y-m-d')) {
                    $ts = date('M d', strtotime((string) $row['last_message_at']));
                }
            ?>
                <div class="inbox-row-wrap <?= $unread > 0 ? 'is-unread' : '' ?>">
                    <a href="index.php?page=portal&action=detail&id=<?= $oid ?>" class="inbox-row-link">
                        <span class="inbox-avatar" aria-hidden="true"><?= htmlspecialchars($row['counterparty_initials']) ?></span>
                        <div class="inbox-row-main">
                            <div class="inbox-title-line">
                                <span class="inbox-title"><?= htmlspecialchars($row['counterparty_name']) ?></span>
                                <span class="inbox-code mono">&middot; <?= htmlspecialchars($row['order_code']) ?></span>
                                <span class="pill <?= ($row['conversation_status'] ?? '') === 'Closed' ? 'pill-muted' : 'pill-ok' ?>" style="font-size:10.5px;">
                                    <?= htmlspecialchars($row['order_status']) ?>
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
                        </div>
                    </a>
                    <div class="inbox-row-tools">
                        <form method="post" action="index.php?page=messages&action=inboxAction" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $oid ?>">
                            <input type="hidden" name="inbox_op" value="<?= $isArch ? 'unarchive' : 'archive' ?>">
                            <input type="hidden" name="return_to" value="index.php?page=portal&inbox=<?= htmlspecialchars($inboxFilter) ?>">
                            <button type="submit" class="inbox-tool-btn" title="<?= $isArch ? 'Restore to Inbox' : 'Archive conversation' ?>"><?= $isArch ? 'Restore' : 'Archive' ?></button>
                        </form>
                        <form method="post" action="index.php?page=messages&action=inboxAction" style="margin:0;"
                              data-confirm="Remove this conversation from your Inbox? Your order and receipt records will stay saved."
                              data-confirm-title="Remove Conversation">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $oid ?>">
                            <input type="hidden" name="inbox_op" value="delete">
                            <input type="hidden" name="return_to" value="index.php?page=portal&inbox=<?= htmlspecialchars($inboxFilter) ?>">
                            <button type="submit" class="inbox-tool-btn is-danger" title="Remove from Inbox">Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<section class="card anim-in">
    <div class="card-h">
        <h2 data-i18n-text="Active Orders">Active Orders (<?= count($activeOrders) ?>)</h2>
    </div>
    <div class="card-b">
        <?php if (empty($activeOrders)): ?>
            <div class="ws-empty">
                <p class="muted" style="margin-bottom:12px;">You have no active orders right now.</p>
                <a href="index.php?page=portal&action=create" class="btn">Place Your First Order</a>
            </div>
        <?php else: ?>
            <div class="customer-order-grid">
                <?php foreach ($activeOrders as $ord):
                    $isWaitingRider = empty($ord['rider_id']);
                    $riderLabel = !empty($ord['rider_name'])
                        ? $ord['rider_name'] . ' (' . $ord['rider_code'] . ')'
                        : ($ord['assignment_status'] === 'pending_rider' && !empty($ord['preferred_rider_name'])
                            ? 'Waiting for ' . $ord['preferred_rider_name']
                            : 'Open to available riders');
                ?>
                    <article class="customer-order-card <?= !$isWaitingRider ? 'is-highlighted' : '' ?>">
                        <div class="co-card-top">
                            <div>
                                <div class="co-code"><?= htmlspecialchars($ord['order_code']) ?></div>
                                <div class="muted small"><?= date('M d, Y · g:i A', strtotime((string) $ord['created_at'])) ?></div>
                            </div>
                            <span class="pill <?= $isWaitingRider ? 'pill-warn' : 'pill-info' ?>">
                                <?= htmlspecialchars($isWaitingRider ? 'Finding Rider' : $ord['status']) ?>
                            </span>
                        </div>

                        <p class="co-note-preview"><?= htmlspecialchars(mb_strimwidth((string) $ord['original_note'], 0, 120, '…')) ?></p>

                        <div class="co-meta-row">
                            <span><strong>Rider:</strong> <?= htmlspecialchars($riderLabel) ?></span>
                            <span><strong>Items:</strong> <?= (int) $ord['item_count'] ?></span>
                            <?php if ((int) ($ord['unread_messages'] ?? 0) > 0): ?>
                                <span class="pill pill-accent"><?= (int) $ord['unread_messages'] ?> unread</span>
                            <?php endif; ?>
                        </div>

                        <div class="progress-track-sm">
                            <div class="progress-fill-sm" style="width:<?= (int) ($ord['progress_percent'] ?? 10) ?>%"></div>
                        </div>

                        <div class="co-card-foot">
                            <a href="index.php?page=portal&action=detail&id=<?= (int) $ord['order_id'] ?>" class="btn sm">
                                Open Order &amp; Chat
                            </a>
                            <?php if (!empty($ord['latest_receipt_id'])): ?>
                                <a href="index.php?page=receipts&action=view&id=<?= (int) $ord['latest_receipt_id'] ?>" class="btn alt sm">
                                    <?= $ord['latest_receipt_type'] === 'preliminary' ? 'Preliminary Summary' : 'View Receipt' ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="card anim-in">
    <?php
    $showArchivedPast = !empty($showArchivedPast);
    $visiblePastCount = (int) ($visiblePastCount ?? count($pastOrders));
    $hiddenPastCount = (int) ($hiddenPastCount ?? 0);
    ?>
    <div class="card-h">
        <div>
            <h2 data-i18n-text="Completed & Past Orders">
                <?= $showArchivedPast ? 'Archived Past Orders' : 'Completed &amp; Past Orders' ?> (<?= count($pastOrders) ?>)
            </h2>
        </div>
        <div class="btns">
            <?php if (!$showArchivedPast && $visiblePastCount > 0): ?>
                <form method="post" action="index.php?page=portal&action=toggleHidePastOrder" style="margin:0;"
                      data-confirm="Archive all completed and cancelled orders from this list? You can still view them anytime under Archived."
                      data-confirm-title="Archive Past Orders">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="past_op" value="hide_all">
                    <input type="hidden" name="return_to" value="index.php?page=portal&inbox=<?= htmlspecialchars($inboxFilter) ?>">
                    <button type="submit" class="btn alt sm">Hide All</button>
                </form>
            <?php endif; ?>
            <?php if ($showArchivedPast): ?>
                <a href="index.php?page=portal&inbox=<?= htmlspecialchars($inboxFilter) ?>" class="btn alt sm">Active List (<?= $visiblePastCount ?>)</a>
            <?php elseif ($hiddenPastCount > 0): ?>
                <a href="index.php?page=portal&inbox=<?= htmlspecialchars($inboxFilter) ?>&past=archived" class="btn alt sm">Archived (<?= $hiddenPastCount ?>)</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-b">
        <?php if (empty($pastOrders)): ?>
            <p class="muted small">
                <?= $showArchivedPast
                    ? 'No archived past orders.'
                    : 'Completed and cancelled orders along with their archived receipts will appear here.' ?>
            </p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="ws-clean-table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Request Summary</th>
                            <th>Status</th>
                            <th>Rider</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pastOrders as $ord): ?>
                            <tr>
                                <td class="nm"><?= htmlspecialchars($ord['order_code']) ?></td>
                                <td><?= htmlspecialchars(mb_strimwidth((string) $ord['original_note'], 0, 80, '…')) ?></td>
                                <td>
                                    <span class="pill <?= $ord['status'] === 'Delivered' ? 'pill-ok' : 'pill-muted' ?>">
                                        <?= htmlspecialchars($ord['status']) ?>
                                    </span>
                                    <?php if (($ord['conversation_status'] ?? '') === 'Closed'): ?>
                                        <span class="muted small"> &middot; Closed</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($ord['rider_name'] ?: '—') ?></td>
                                <td class="nowrap"><?= date('M d, Y', strtotime((string) $ord['created_at'])) ?></td>
                                <td>
                                    <div class="btns">
                                        <a href="index.php?page=portal&action=detail&id=<?= (int) $ord['order_id'] ?>" class="btn alt sm">Details</a>
                                        <?php if (!empty($ord['latest_receipt_id'])): ?>
                                            <a href="index.php?page=receipts&action=view&id=<?= (int) $ord['latest_receipt_id'] ?>" class="btn sm">Receipt</a>
                                        <?php endif; ?>
                                        <form method="post" action="index.php?page=portal&action=toggleHidePastOrder" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                            <input type="hidden" name="order_id" value="<?= (int) $ord['order_id'] ?>">
                                            <input type="hidden" name="past_op" value="<?= $showArchivedPast ? 'restore' : 'hide' ?>">
                                            <input type="hidden" name="return_to" value="index.php?page=portal&inbox=<?= htmlspecialchars($inboxFilter) ?><?= $showArchivedPast ? '&past=archived' : '' ?>">
                                            <button type="submit" class="btn alt sm"><?= $showArchivedPast ? 'Restore' : 'Hide' ?></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
