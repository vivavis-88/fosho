<div class="card slcard">
    <div class="sl-head">
        <h2>Customer Records</h2>
        <a href="index.php?page=customers&action=create" class="btn sm">+ Add Customer</a>
    </div>

    <form method="get" action="index.php" class="sl-filters">
        <input type="hidden" name="page" value="customers">
        <label>
            Status
            <select name="status" class="f">
                <option value="">All Customers</option>
                <option value="active" <?= ($statusFilter === 'active') ? 'selected' : '' ?>>Active Only</option>
                <option value="inactive" <?= ($statusFilter === 'inactive') ? 'selected' : '' ?>>Inactive Only</option>
            </select>
        </label>
        <button type="submit" class="btn sm">Filter</button>
        <a href="index.php?page=customers" class="btn alt sm">Reset</a>
    </form>

    <div class="sl-body">
        <table class="js-datatable" id="customersTable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Full Name</th>
                    <th>Contact Number</th>
                    <th>Orders</th>
                    <th>Deliveries</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $c): ?>
                    <?php $hasLinks = ((int) $c['delivery_count'] + (int) ($c['order_count'] ?? 0)) > 0; ?>
                    <tr>
                        <td>#<?= (int) $c['customer_id'] ?></td>
                        <td class="nm">
                            <a href="index.php?page=customers&action=detail&id=<?= (int) $c['customer_id'] ?>" class="text-link">
                                <?= htmlspecialchars($c['full_name']) ?>
                            </a>
                        </td>
                        <td><?= htmlspecialchars($c['contact_no']) ?></td>
                        <td><?= (int) ($c['order_count'] ?? 0) ?></td>
                        <td><?= (int) $c['delivery_count'] ?></td>
                        <td>
                            <span class="st-tag st-<?= ((bool) $c['is_active']) ? 'ok' : 'bad' ?>">
                                <span class="st-dot" aria-hidden="true"></span>
                                <?= ((bool) $c['is_active']) ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td>
                            <div class="btns">
                                <a href="index.php?page=customers&action=detail&id=<?= (int) $c['customer_id'] ?>" class="btn alt sm">Orders</a>
                                <a href="index.php?page=customers&action=edit&id=<?= (int) $c['customer_id'] ?>" class="btn alt sm">Edit</a>
                                <form method="post" action="index.php?page=customers&action=delete" style="display:inline;"
                                      data-confirm="<?= $hasLinks ? 'This customer has existing orders or deliveries and will be deactivated instead of deleted. Continue?' : 'Permanently delete customer ' . htmlspecialchars($c['full_name']) . '?' ?>"
                                      data-confirm-title="Remove Customer">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                                    <input type="hidden" name="customer_id" value="<?= (int) $c['customer_id'] ?>">
                                    <button type="submit" class="btn red sm"><?= $hasLinks ? 'Deactivate' : 'Delete' ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
