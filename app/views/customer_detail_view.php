<div class="btns" style="margin-bottom:var(--s4);">
    <a href="index.php?page=customers" class="btn alt sm">&larr; Back to Customers</a>
    <a href="index.php?page=customers&action=edit&id=<?= (int) $customer['customer_id'] ?>" class="btn alt sm">Edit Customer</a>
    <a href="index.php?page=orders&customer_id=<?= (int) $customer['customer_id'] ?>" class="btn sm">Filter in Orders</a>
</div>

<div class="card anim-in" style="margin-bottom:var(--s4);">
    <div class="ws-panel-head">
        <div>
            <h2 style="margin:0;"><?= htmlspecialchars($customer['full_name']) ?></h2>
            <p class="muted" style="margin-top:4px;">
                Customer #<?= (int) $customer['customer_id'] ?> &middot; <?= htmlspecialchars($customer['contact_no']) ?> &middot;
                Added <?= date('M d, Y', strtotime($customer['created_at'])) ?>
            </p>
        </div>
        <span class="st-tag st-<?= ((bool) $customer['is_active']) ? 'ok' : 'bad' ?>">
            <span class="st-dot"></span><?= ((bool) $customer['is_active']) ? 'Active' : 'Inactive' ?>
        </span>
    </div>

    <!-- Saved Customer Profile Addresses (Separate from per-order temporary addresses) -->
    <div class="ws-section" style="margin-top:var(--s3);padding-bottom:0;border-bottom:0;">
        <div class="ws-section-head">
            <h3 style="margin:0;">Saved Profile Addresses (<?= count($savedAddresses ?? []) ?>)</h3>
            <span class="muted" style="font-size:12px;">Order-specific addresses never overwrite these saved profile entries.</span>
        </div>

        <?php if (empty($savedAddresses)): ?>
            <p class="muted" style="font-size:13px;">No saved profile addresses yet.</p>
        <?php else: ?>
            <?php foreach ($savedAddresses as $sa): ?>
                <div class="li">
                    <div>
                        <b><?= htmlspecialchars($sa['label']) ?><?= !empty($sa['is_default']) ? ' (Default)' : '' ?></b>
                        <small>
                            <?= htmlspecialchars($sa['formatted_address']) ?>
                            <?php if (!empty($sa['landmarks_directions'])): ?>
                                &middot; <?= htmlspecialchars($sa['landmarks_directions']) ?>
                            <?php endif; ?>
                        </small>
                    </div>
                    <form method="post" action="index.php?page=customers&action=removeAddress"
                          data-confirm="Remove this saved address from the customer profile? Past orders are unaffected."
                          data-confirm-title="Remove Saved Address">
                        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                        <input type="hidden" name="customer_id" value="<?= (int) $customer['customer_id'] ?>">
                        <input type="hidden" name="address_id" value="<?= (int) $sa['address_id'] ?>">
                        <button type="submit" class="btn alt sm">Remove</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <details class="ws-disclosure" style="margin-top:10px;">
            <summary class="text-link" style="font-size:12.5px;">+ Add Saved Customer Address</summary>
            <form method="post" action="index.php?page=customers&action=addAddress" class="ws-subform">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                <input type="hidden" name="customer_id" value="<?= (int) $customer['customer_id'] ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Label *</label>
                        <input type="text" name="label" value="Home" placeholder="Home, Office, Condo" required>
                    </div>
                    <div class="form-group">
                        <label>Landmarks / Directions (Optional)</label>
                        <input type="text" name="landmarks_directions" placeholder="e.g. Beside corner bakery">
                    </div>
                    <div class="form-group full">
                        <label>Formatted Address *</label>
                        <input type="text" name="formatted_address" placeholder="House no., street, barangay, city" required>
                    </div>
                    <div class="form-group full">
                        <label class="checkline">
                            <input type="checkbox" name="is_default" value="1">
                            Set as default saved address
                        </label>
                    </div>
                </div>
                <div class="btns" style="margin-top:10px;">
                    <button type="submit" class="btn sm">Save Address</button>
                </div>
            </form>
        </details>
    </div>
</div>

<div class="card slcard anim-in" style="margin-bottom:var(--s4);">
    <div class="sl-head">
        <h2>Related Customer Orders (<?= count($orders) ?>)</h2>
    </div>
    <div class="sl-body">
        <?php if (empty($orders)): ?>
            <p class="muted">No smart rider orders recorded for this customer yet.</p>
        <?php else: ?>
            <div class="ws-items-table-wrap">
                <table class="ws-clean-table">
                    <thead>
                        <tr>
                            <th>Order Ref</th>
                            <th>Request Summary</th>
                            <th>Rider</th>
                            <th>Stage</th>
                            <th class="n">Expenses</th>
                            <th>Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td class="nm"><?= htmlspecialchars($o['order_code']) ?></td>
                                <td><?= htmlspecialchars(mb_strimwidth($o['original_note'], 0, 72, '...')) ?></td>
                                <td><?= htmlspecialchars($o['rider_name'] ?? 'Unassigned') ?></td>
                                <td>
                                    <span class="st-tag st-<?= ($o['status'] === 'Delivered') ? 'ok' : (($o['status'] === 'Cancelled') ? 'bad' : 'accent') ?>">
                                        <span class="st-dot"></span><?= htmlspecialchars($o['status']) ?>
                                    </span>
                                </td>
                                <td class="n mono">P<?= number_format((float) $o['total_expenses'], 2) ?></td>
                                <td><?= date('M d, Y', strtotime($o['created_at'])) ?></td>
                                <td class="n"><a href="index.php?page=orders&action=detail&id=<?= (int) $o['order_id'] ?>" class="text-link">Review &rarr;</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card slcard anim-in">
    <div class="sl-head">
        <h2>Associated Deliveries (<?= count($deliveries) ?>)</h2>
    </div>
    <div class="sl-body">
        <?php if (empty($deliveries)): ?>
            <p class="muted">No delivery records linked to this customer yet.</p>
        <?php else: ?>
            <div class="ws-items-table-wrap">
                <table class="ws-clean-table">
                    <thead>
                        <tr>
                            <th>Tracking Code</th>
                            <th>Parcel</th>
                            <th>Rider</th>
                            <th>Delivery Status</th>
                            <th>Created</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deliveries as $d): ?>
                            <tr>
                                <td class="nm"><?= htmlspecialchars($d['tracking_code']) ?></td>
                                <td><?= htmlspecialchars($d['parcel_description']) ?></td>
                                <td><?= htmlspecialchars($d['rider_name'] ?? 'Unassigned') ?></td>
                                <td>
                                    <span class="st-tag st-<?= ($d['status_name'] === 'Verified') ? 'ok' : (in_array($d['status_name'], ['Failed', 'Cancelled', 'Verification Rejected'], true) ? 'bad' : 'accent') ?>">
                                        <span class="st-dot"></span><?= htmlspecialchars($d['status_name']) ?>
                                    </span>
                                </td>
                                <td><?= date('M d, Y', strtotime($d['created_at'])) ?></td>
                                <td class="n"><a href="index.php?page=deliveries&action=detail&id=<?= (int) $d['delivery_id'] ?>" class="text-link">View &rarr;</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
