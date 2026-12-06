<?php
function adminOrderTone(string $status): string {
    return match ($status) {
        'Delivered' => 'ok',
        'Cancelled' => 'bad',
        'Needs Attention' => 'warn',
        'Ready for Delivery', 'Out for Delivery' => 'accent',
        default => 'muted',
    };
}
?>

<div class="ws-summary-strip anim-in">
    <div class="ws-metric">
        <span class="ws-metric-k" data-i18n-text="Total Orders">Total Orders</span>
        <strong class="ws-metric-v"><?= (int) ($stats['total_orders'] ?? 0) ?></strong>
    </div>
    <div class="ws-metric">
        <span class="ws-metric-k" data-i18n-text="Active Orders">Active Orders</span>
        <strong class="ws-metric-v"><?= (int) ($stats['active_orders'] ?? 0) ?></strong>
    </div>
    <div class="ws-metric">
        <span class="ws-metric-k" data-i18n-text="Needs Attention">Needs Attention</span>
        <strong class="ws-metric-v <?= ((int) ($stats['attention_orders'] ?? 0) > 0) ? 'txt-warn' : '' ?>"><?= (int) ($stats['attention_orders'] ?? 0) ?></strong>
    </div>
    <div class="ws-metric">
        <span class="ws-metric-k" data-i18n-text="Delivered">Delivered</span>
        <strong class="ws-metric-v txt-ok"><?= (int) ($stats['delivered_orders'] ?? 0) ?></strong>
    </div>
</div>

<div class="card slcard anim-in">
    <div class="sl-head">
        <h2 data-i18n-text="Customer Orders Oversight">Customer Orders Oversight</h2>
        <div class="btns">
            <button type="button" class="btn sm" onclick="document.getElementById('adminCreateOrderPanel').classList.toggle('is-collapsed')">+ Order on Behalf of Customer</button>
            <a href="index.php?page=customers" class="btn alt sm" data-i18n-text="Customer Registry">Customer Registry</a>
            <a href="index.php?page=deliveries" class="btn alt sm" data-i18n-text="Deliveries">Deliveries</a>
        </div>
    </div>

    <!-- Controlled Administrator-Only Order Creation (Part 2B) -->
    <div id="adminCreateOrderPanel" class="is-collapsed" style="padding:16px 24px;border-bottom:1px solid var(--line);background:var(--surface-2);">
        <div class="ws-section-head" style="margin-bottom:10px;">
            <h3 style="margin:0;">Create Order on Behalf of Customer (Admin Controlled)</h3>
            <button type="button" class="btn alt sm" onclick="document.getElementById('adminCreateOrderPanel').classList.add('is-collapsed')">Close</button>
        </div>
        <form method="post" action="index.php?page=orders&action=storeOnBehalf">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
            <div class="form-grid" style="margin-bottom:12px;">
                <div class="form-group">
                    <label>Existing Customer (Optional)</label>
                    <select name="customer_id" class="f">
                        <option value="0">— Or enter new customer below —</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['customer_id'] ?>"><?= htmlspecialchars($c['full_name'] . ' (' . $c['contact_no'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Assign Rider (Optional — leave blank for Open Pool)</label>
                    <select name="rider_id" class="f">
                        <option value="0">Open Available Rider Pool</option>
                        <?php foreach ($riders as $r): ?>
                            <option value="<?= (int) $r['rider_id'] ?>"><?= htmlspecialchars($r['rider_code'] . ' - ' . $r['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>New Customer Name (if not selected above)</label>
                    <input type="text" name="customer_name" placeholder="Full name">
                </div>
                <div class="form-group">
                    <label>Customer Contact</label>
                    <input type="text" name="customer_contact" placeholder="09XX-XXX-XXXX">
                </div>
                <div class="form-group full">
                    <label>Customer Order Request *</label>
                    <textarea name="original_note" rows="2" required placeholder="e.g. Buy 4 burgers from Jollibee and 2 bottled waters"></textarea>
                </div>
                <div class="form-group full">
                    <label>Delivery Address *</label>
                    <input type="text" name="delivery_address" required placeholder="Street, Barangay, City, Province">
                </div>
            </div>
            <button type="submit" class="btn sm">Create Controlled Order</button>
        </form>
    </div>

    <form method="get" action="index.php" class="sl-filters">
        <input type="hidden" name="page" value="orders">
        <label style="max-width:240px;">
            <span data-i18n-text="Search">Search</span>
            <input type="text" name="q" value="<?= htmlspecialchars($filters['q'] ?? '') ?>" placeholder="Order ref, customer, note...">
        </label>
        <label>
            <span data-i18n-text="Status">Status</span>
            <select name="status" class="f">
                <option value="">All Stages</option>
                <?php foreach ($statuses as $st): ?>
                    <option value="<?= htmlspecialchars($st) ?>" <?= (($filters['status'] ?? '') === $st) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($st) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Assignment</span>
            <select name="assignment_status" class="f">
                <option value="">All Requests</option>
                <option value="pending_rider" <?= (($filters['assignment_status'] ?? '') === 'pending_rider') ? 'selected' : '' ?>>Pending Preferred Rider</option>
                <option value="open_pool" <?= (($filters['assignment_status'] ?? '') === 'open_pool') ? 'selected' : '' ?>>Open Pool (Unassigned)</option>
                <option value="accepted" <?= (($filters['assignment_status'] ?? '') === 'accepted') ? 'selected' : '' ?>>Accepted / Assigned</option>
            </select>
        </label>
        <label>
            <span data-i18n-text="Rider">Rider</span>
            <select name="rider_id" class="f">
                <option value="">All Riders</option>
                <?php foreach ($riders as $r): ?>
                    <option value="<?= (int) $r['rider_id'] ?>" <?= ((string) ($filters['rider_id'] ?? '') === (string) $r['rider_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($r['rider_code'] . ' - ' . $r['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span data-i18n-text="Customer">Customer</span>
            <select name="customer_id" class="f">
                <option value="">All Customers</option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= (int) $c['customer_id'] ?>" <?= ((string) ($filters['customer_id'] ?? '') === (string) $c['customer_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Date From
            <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>">
        </label>
        <label>
            Date To
            <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>">
        </label>
        <button type="button" class="btn alt sm" data-fill-today title="Fill today's date">
            <span data-i18n-text="Fill Date Today">Fill Date Today</span>
        </button>
        <button type="submit" class="btn sm" data-i18n-text="Filter">Filter</button>
        <a href="index.php?page=orders" class="btn alt sm" data-i18n-text="Reset">Reset</a>
    </form>

    <div class="sl-body">
        <?php if (empty($orders)): ?>
            <p class="muted" data-i18n-text="No customer orders recorded for the selected filters.">No customer orders recorded for the selected filters.</p>
        <?php else: ?>
            <table class="js-datatable" id="adminOrdersTable">
                <thead>
                    <tr>
                        <th>Order Ref</th>
                        <th>Customer</th>
                        <th>Rider</th>
                        <th>Items / Stops</th>
                        <th>Progress</th>
                        <th class="n">Expenses</th>
                        <th>Delivery</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o): ?>
                        <?php $tone = adminOrderTone($o['status']); ?>
                        <tr>
                            <td class="nm"><?= htmlspecialchars($o['order_code']) ?></td>
                            <td>
                                <a href="index.php?page=customers&action=detail&id=<?= (int) $o['customer_id'] ?>" class="text-link">
                                    <?= htmlspecialchars($o['customer_name']) ?>
                                </a>
                            </td>
                            <td>
                                <?= htmlspecialchars($o['rider_name'] ? ($o['rider_code'] . ' - ' . $o['rider_name']) : 'Unassigned') ?>
                                <?php if (($o['assignment_status'] ?? '') === 'pending_rider' && !empty($o['preferred_rider_name'])): ?>
                                    <div class="muted" style="font-size:11px;">Offered to <?= htmlspecialchars($o['preferred_rider_name']) ?></div>
                                <?php elseif (($o['assignment_status'] ?? '') === 'open_pool' && empty($o['rider_id'])): ?>
                                    <div class="muted" style="font-size:11px;">Open Rider Pool</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= (int) $o['collected_item_count'] ?>/<?= (int) $o['item_count'] ?> items
                                <span class="muted">&middot; <?= (int) $o['stop_count'] ?> stop(s)</span>
                                <?php if (!empty($o['selected_stores_summary'])): ?>
                                    <div class="muted" style="font-size:11.5px;"><?= htmlspecialchars(mb_strimwidth((string) $o['selected_stores_summary'], 0, 48, '...')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="st-tag st-<?= $tone ?>">
                                    <span class="st-dot"></span><?= htmlspecialchars($o['status']) ?>
                                </span>
                                <span class="muted mono" style="font-size:11.5px;margin-left:4px;"><?= (int) $o['progress_percent'] ?>%</span>
                                <?php if ((int) ($o['open_support_count'] ?? 0) > 0): ?>
                                    <div class="txt-warn" style="font-size:11px;"><?= (int) $o['open_support_count'] ?> open support ticket(s)</div>
                                <?php endif; ?>
                                <?php if ((int) ($o['receipt_count'] ?? 0) > 0): ?>
                                    <div class="muted" style="font-size:11px;"><?= (int) $o['receipt_count'] ?> receipt(s) · <?= htmlspecialchars((string) ($o['payment_status'] ?? 'Unpaid')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="n mono">P<?= number_format((float) $o['total_expenses'], 2) ?></td>
                            <td>
                                <?php if (!empty($o['delivery_tracking_code'])): ?>
                                    <a href="index.php?page=deliveries&action=detail&id=<?= (int) $o['delivery_id'] ?>" class="text-link mono" style="font-size:12px;">
                                        <?= htmlspecialchars($o['delivery_tracking_code']) ?>
                                    </a>
                                    <div class="muted" style="font-size:11px;"><?= htmlspecialchars($o['delivery_status_name'] ?? '') ?></div>
                                <?php else: ?>
                                    <span class="muted">Not linked</span>
                                <?php endif; ?>
                            </td>
                            <td><?= date('M d, Y', strtotime($o['created_at'])) ?></td>
                            <td>
                                <a href="index.php?page=orders&action=detail&id=<?= (int) $o['order_id'] ?>" class="btn alt sm">Review</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
