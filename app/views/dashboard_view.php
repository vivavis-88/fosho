<?php
$mode = $dashboardData['mode'] ?? 'Rider';
$stats = $dashboardData['stats'] ?? [];
?>

<?php if ($mode === 'Administrator'): ?>
    <div class="grid" style="margin-bottom:var(--s4);">
        <div class="stat anim-in">
            <span class="k">Total Deliveries</span>
            <div class="v" data-count-to="<?= (int) ($stats['total_deliveries'] ?? 0) ?>"><?= (int) ($stats['total_deliveries'] ?? 0) ?></div>
            <span class="muted">All recorded parcels</span>
        </div>
        <div class="stat anim-in">
            <span class="k">Pending Rider Applications</span>
            <div class="v" style="color:var(--qty);" data-count-to="<?= (int) ($dashboardData['pending_applications_count'] ?? 0) ?>"><?= (int) ($dashboardData['pending_applications_count'] ?? 0) ?></div>
            <span class="muted"><a href="index.php?page=riders" class="text-link">Review &amp; notify Gmail &rarr;</a></span>
        </div>
        <div class="stat anim-in">
            <span class="k">Active Riders</span>
            <div class="v" data-count-to="<?= (int) ($dashboardData['active_riders'] ?? 0) ?>"><?= (int) ($dashboardData['active_riders'] ?? 0) ?></div>
            <span class="muted">Rate: P<?= number_format((float) ($dashboardData['current_rate'] ?? 0), 2) ?> &middot; Quota: <?= (int) ($dashboardData['daily_quota'] ?? 10) ?>/day</span>
        </div>
        <div class="stat inv anim-in">
            <span class="k">Verified Payouts</span>
            <div class="v mny">P<?= number_format((float) ($stats['total_payout'] ?? 0), 2) ?></div>
            <span class="muted"><?= (int) ($stats['verified_count'] ?? 0) ?> verified deliveries</span>
        </div>
    </div>

    <?php if (!empty($dashboardData['pending_applications'])): ?>
        <div class="card anim-in" style="margin-bottom:var(--s4);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--s3);gap:10px;flex-wrap:wrap;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <h2 style="margin:0;">New Rider Applications</h2>
                    <span class="st-tag st-warn"><span class="st-dot"></span><?= (int) ($dashboardData['pending_applications_count'] ?? 0) ?> Awaiting Review</span>
                </div>
                <a href="index.php?page=riders" class="btn sm">Manage Applications</a>
            </div>
            <?php foreach ($dashboardData['pending_applications'] as $app): ?>
                <div class="li">
                    <div>
                        <b><?= htmlspecialchars($app['full_name']) ?></b>
                        <small><?= htmlspecialchars(!empty($app['email']) ? $app['email'] : (!empty($app['username']) ? '@' . $app['username'] : 'No email')) ?> &middot; <?= htmlspecialchars($app['vehicle_type']) ?> &middot; License: <?= htmlspecialchars($app['license_no']) ?></small>
                    </div>
                    <a href="index.php?page=riders" class="btn ok sm">Review</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="grid">
        <div class="card s2 anim-in">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--s3);">
                <h2 style="margin:0;">Pending Proof Verification</h2>
                <a href="index.php?page=deliveries" class="btn alt sm">View All</a>
            </div>
            <?php if (empty($dashboardData['pending_verification'])): ?>
                <p class="muted">No deliveries awaiting admin review.</p>
            <?php else: ?>
                <?php foreach ($dashboardData['pending_verification'] as $item): ?>
                    <div class="li">
                        <div>
                            <b><?= htmlspecialchars($item['tracking_code']) ?></b>
                            <small><?= htmlspecialchars($item['rider_name'] ?? 'Unassigned') ?> &middot; Proof: <?= htmlspecialchars($item['proof_note'] ?? '') ?></small>
                        </div>
                        <a href="index.php?page=deliveries&action=detail&id=<?= (int) $item['delivery_id'] ?>" class="btn sm">Review</a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card s2 anim-in">
            <h2>Recent Audit Trail</h2>
            <?php if (empty($dashboardData['recent_events'])): ?>
                <p class="muted">No audit events recorded yet.</p>
            <?php else: ?>
                <?php foreach ($dashboardData['recent_events'] as $ev): ?>
                    <div class="li">
                        <div>
                            <b><?= htmlspecialchars($ev['tracking_code']) ?> &rarr; <?= htmlspecialchars($ev['status_name']) ?></b>
                            <small>By <?= htmlspecialchars($ev['actor_name']) ?> &middot; <?= htmlspecialchars($ev['note'] ?? '') ?></small>
                        </div>
                        <span class="muted" style="font-size:11.5px;"><?= date('M d, H:i', strtotime($ev['created_at'])) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($dashboardData['recent_orders'])): ?>
        <div class="card anim-in" style="margin-top:var(--s4);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--s3);flex-wrap:wrap;gap:8px;">
                <h2 style="margin:0;" data-i18n-text="Recent Customer Orders">Recent Customer Orders</h2>
                <a href="index.php?page=orders" class="btn alt sm" data-i18n-text="View All Orders">View All Orders</a>
            </div>
            <?php foreach ($dashboardData['recent_orders'] as $ro): ?>
                <div class="li">
                    <div>
                        <b><?= htmlspecialchars($ro['order_code']) ?> &middot; <?= htmlspecialchars($ro['customer_name']) ?></b>
                        <small>
                            <?= htmlspecialchars($ro['rider_name'] ?? 'Unassigned') ?> &middot;
                            <?= (int) $ro['collected_item_count'] ?> of <?= (int) $ro['item_count'] ?> product(s) &middot;
                            <span class="st-tag st-<?= ($ro['status'] === 'Delivered') ? 'ok' : (($ro['status'] === 'Needs Attention') ? 'warn' : 'accent') ?>">
                                <span class="st-dot"></span><?= htmlspecialchars($ro['status']) ?>
                            </span>
                        </small>
                    </div>
                    <a href="index.php?page=orders&action=detail&id=<?= (int) $ro['order_id'] ?>" class="btn alt sm">Review</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php elseif ($mode === 'Customer'): ?>
    <?php
    $activeOrders = $dashboardData['active_orders'] ?? [];
    $pastOrders = $dashboardData['past_orders'] ?? [];
    $availCount = (int) ($dashboardData['available_riders_count'] ?? 0);
    $area = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
    $notifs = $notifications ?? [];
    ?>
    <section class="rider-hub-grid anim-in" style="margin-bottom:var(--s4);" aria-label="Customer quick actions">
        <div class="hub-card hub-tone-emerald hub-card-primary">
            <img class="hub-card-bg hub-card-bg-portrait" src="assets/images/hub_customer_order.jpg" alt="" loading="lazy" aria-hidden="true">
            <div class="hub-card-scrim" aria-hidden="true"></div>
            <div class="hub-card-content">
                <div class="hub-card-top">
                    <span class="hub-card-num mono">01</span>
                    <span class="hub-pill <?= $availCount > 0 ? 'hub-pill-ok' : 'hub-pill-warn' ?>">
                        <span class="hub-pill-dot" aria-hidden="true"></span><?= $availCount ?> Available Rider(s)
                    </span>
                </div>
                <div class="hub-card-copy">
                    <h2 data-i18n-text="Place a New Order">Place a New Order</h2>
                    <p>Order from local stores in <?= htmlspecialchars($area['city']) ?> and pick an available rider.</p>
                </div>
                <div class="hub-card-foot">
                    <a href="index.php?page=portal&action=create" class="hub-btn hub-btn-solid" data-i18n-text="+ New Order">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                        <span>+ New Order</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="hub-card hub-tone-slate">
            <img class="hub-card-bg" src="assets/images/hub_customer_track.jpg" alt="" loading="lazy" aria-hidden="true">
            <div class="hub-card-scrim" aria-hidden="true"></div>
            <div class="hub-card-content">
                <div class="hub-card-top">
                    <span class="hub-card-num mono">02</span>
                    <span class="hub-pill hub-pill-accent">
                        <span class="hub-pill-dot" aria-hidden="true"></span><?= count($activeOrders) ?> Active
                    </span>
                </div>
                <div class="hub-card-copy">
                    <h2 data-i18n-text="My Orders & Receipts">My Orders &amp; Receipts</h2>
                    <p>Track delivery progress, chat live with your rider, confirm receipts &amp; download PDFs.</p>
                </div>
                <div class="hub-card-foot">
                    <a href="index.php?page=portal" class="hub-btn hub-btn-glass" data-i18n-text="Open My Orders">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/></svg>
                        <span>Open My Orders</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="hub-card hub-tone-bronze">
            <img class="hub-card-bg" src="assets/images/hub_customer_profile.jpg" alt="" loading="lazy" aria-hidden="true">
            <div class="hub-card-scrim" aria-hidden="true"></div>
            <div class="hub-card-content">
                <div class="hub-card-top">
                    <span class="hub-card-num mono">03</span>
                    <span class="hub-pill">Profile</span>
                </div>
                <div class="hub-card-copy">
                    <h2 data-i18n-text="Profile & Addresses">Profile &amp; Addresses</h2>
                    <p>Customize your receipt display name, default payment, and saved delivery addresses.</p>
                </div>
                <div class="hub-card-foot">
                    <a href="index.php?page=portal&action=profile" class="hub-btn hub-btn-glass" data-i18n-text="Manage Profile">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span>Manage Profile</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <?php if (!empty($notifs)): ?>
        <section class="card anim-in" style="margin-bottom:var(--s4);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--s3);gap:8px;">
                <h2 style="margin:0;">Notifications (<?= count($notifs) ?>)</h2>
                <form method="post" action="index.php?page=portal&action=markNotificationsRead" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                    <input type="hidden" name="return_to" value="index.php?page=dashboard">
                    <button type="submit" class="btn alt sm">Mark Read</button>
                </form>
            </div>
            <?php foreach ($notifs as $n): ?>
                <div class="li">
                    <div>
                        <b><?= htmlspecialchars($n['title']) ?></b>
                        <small><?= htmlspecialchars($n['body']) ?></small>
                    </div>
                    <a href="<?= htmlspecialchars($n['link_url'] ?: 'index.php?page=portal') ?>" class="btn alt sm">Open</a>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="card anim-in">
        <div class="ws-panel-head" style="margin-bottom:var(--s3);">
            <div>
                <h2 style="margin:0;">Active Orders</h2>
                <p class="muted" style="font-size:12.5px;margin-top:2px;">Open an order to message your rider, view your handoff code, or confirm your receipt.</p>
            </div>
            <a href="index.php?page=portal" class="text-link" style="font-size:13px;">All orders (<?= count($activeOrders) + count($pastOrders) ?>) &rarr;</a>
        </div>
        <?php if (empty($activeOrders)): ?>
            <p class="muted" style="font-size:13px;">No active orders right now. Tap "+ New Order" above to request an errand or delivery.</p>
        <?php else: ?>
            <?php foreach (array_slice($activeOrders, 0, 5) as $co): ?>
                <div class="li">
                    <div>
                        <b><?= htmlspecialchars($co['order_code']) ?></b>
                        <span class="st-tag st-accent" style="margin-left:8px;"><span class="st-dot"></span><?= htmlspecialchars(empty($co['rider_id']) ? 'Finding Rider' : $co['status']) ?></span>
                        <?php if ((int) ($co['unread_messages'] ?? 0) > 0): ?>
                            <span class="st-tag st-warn" style="margin-left:6px;"><?= (int) $co['unread_messages'] ?> unread</span>
                        <?php endif; ?>
                        <small><?= htmlspecialchars(mb_strimwidth((string) $co['original_note'], 0, 90, '…')) ?></small>
                    </div>
                    <a href="index.php?page=portal&action=detail&id=<?= (int) $co['order_id'] ?>" class="btn sm">Open</a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
<?php else: ?>
    <?php
    $dailyQuota = max(1, (int) ($dashboardData['daily_quota'] ?? 10));
    $todayVerified = (int) ($stats['today_verified_count'] ?? 0);
    $todayEarnings = (float) ($stats['today_earnings'] ?? 0);
    $orderStats = $dashboardData['order_stats'] ?? [];
    $activeOrderCount = (int) ($orderStats['active_orders'] ?? 0);
    $attentionCount = (int) ($orderStats['attention_orders'] ?? 0);
    $activeOrders = $dashboardData['active_orders'] ?? [];
    $assignedDeliveries = $dashboardData['assigned_deliveries'] ?? [];
    $recentVerified = $dashboardData['recent_verified'] ?? [];
    $area = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
    $areaDisplay = trim(($area['city'] ?? 'Cadiz City') . ', ' . ($area['province'] ?? 'Negros Occidental') . ', ' . ($area['country_name'] ?? 'Philippines'), ', ');
    $curAvail = $riderAvailability['availability_status'] ?? 'Unavailable';
    $incoming = $incomingRequests ?? [];
    ?>

    <!-- Explicit Rider Availability Bar (Never assumed from login) -->
    <section class="card anim-in rider-avail-bar" style="margin-bottom:var(--s3);">
        <div class="rider-avail-inner">
            <div>
                <div class="small muted">RIDER AVAILABILITY</div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="avail-dot <?= strtolower($curAvail) ?>"><?= htmlspecialchars($curAvail) ?></span>
                    <span class="muted small">
                        <?php if ($curAvail === 'Available'): ?>
                            Visible to customers for new orders
                            <?php if (!empty($riderAvailability['availability_expires_at'])): ?>
                                (auto-expires <?= date('g:i A', strtotime($riderAvailability['availability_expires_at'])) ?>)
                            <?php endif; ?>
                        <?php elseif ($curAvail === 'Busy'): ?>
                            Focused on active orders (hidden from new customer requests)
                        <?php else: ?>
                            Offline — switch to Available to receive incoming customer order requests
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            <form method="post" action="index.php?page=workspace&action=setAvailability" class="avail-switch-group">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                <input type="hidden" name="return_to" value="index.php?page=dashboard">
                <?php foreach (Rider::AVAILABILITY_STATUSES as $stOpt): ?>
                    <button type="submit" name="availability_status" value="<?= htmlspecialchars($stOpt) ?>"
                            class="btn <?= $curAvail === $stOpt ? '' : 'alt' ?> sm">
                        <?= htmlspecialchars($stOpt) ?>
                    </button>
                <?php endforeach; ?>
            </form>
        </div>
    </section>

    <?php if (!empty($incoming)): ?>
    <section class="card anim-in incoming-alert-card" style="margin-bottom:var(--s3);">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:var(--s2);">
            <div style="display:flex;align-items:center;gap:8px;">
                <h2 style="margin:0;">Incoming Customer Requests</h2>
                <span class="st-tag st-warn"><span class="st-dot"></span><?= count($incoming) ?> Waiting</span>
            </div>
            <a href="index.php?page=workspace" class="btn sm">Review in Workspace</a>
        </div>
        <?php foreach (array_slice($incoming, 0, 3) as $req): ?>
            <div class="li">
                <div>
                    <b><?= htmlspecialchars($req['order_code']) ?> &middot; <?= htmlspecialchars($req['customer_name']) ?></b>
                    <span class="muted small" style="margin-left:6px;"><?= $req['assignment_status'] === 'pending_rider' ? 'Requested You' : 'Open Pool' ?></span>
                    <small><?= htmlspecialchars(mb_strimwidth((string) $req['original_note'], 0, 95, '…')) ?></small>
                </div>
                <form method="post" action="index.php?page=workspace&action=acceptRequest" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $req['order_id'] ?>">
                    <button type="submit" class="btn ok sm">Accept Order</button>
                </form>
            </div>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <!-- Active Service Area Context Strip (Separate from Customer Destination) -->
    <section class="rider-pulse-bar anim-in" aria-label="Selected operating service area">
        <div class="rider-pulse-left">
            <span class="rider-pulse-label" data-i18n-text="Service Area">Service Area</span>
            <strong><?= htmlspecialchars($areaDisplay) ?></strong>
            <span class="muted" style="font-size:12px;">(&le; <?= (int) round((float) ($area['radius_km'] ?? 15)) ?> km)</span>
        </div>
        <details class="ws-disclosure">
            <summary class="text-link" style="font-size:12.5px;" data-i18n-text="Change Operating City">Change Operating City</summary>
            <form method="post" action="index.php?page=stores&action=setServiceArea" class="ws-subform" style="margin-top:10px;width:100%;">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                <input type="hidden" name="return_to" value="dashboard">
                <div class="ws-quick-row">
                    <select name="preset_city" class="f" style="min-width:200px;max-width:260px;">
                        <option value="">— Choose Philippine City —</option>
                        <?php foreach (($cityPresets ?? Setting::PH_CITY_PRESETS) as $cName => $cMeta): ?>
                            <option value="<?= htmlspecialchars($cName) ?>" <?= (strcasecmp((string) ($area['city'] ?? ''), $cName) === 0) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cName . ' (' . $cMeta['province'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="custom_city" placeholder="Or type PH municipality..." style="max-width:200px;">
                    <input type="text" name="custom_province" placeholder="Province (optional)" style="max-width:170px;">
                    <button type="submit" class="btn sm" data-i18n-text="Set Area">Set Area</button>
                    <?php if (($area['source'] ?? '') === 'rider_selected'): ?>
                        <button type="submit" name="reset_default" value="1" class="btn alt sm">Reset Default</button>
                    <?php endif; ?>
                </div>
            </form>
        </details>
    </section>

    <!-- 3 Primary Daily Rider Destinations -->
    <section class="rider-hub-grid anim-in" aria-label="Primary actions">
        <div class="hub-card hub-tone-teal hub-card-primary">
            <img class="hub-card-bg hub-card-bg-portrait" src="assets/images/hub_rider_orders.jpg" alt="" loading="lazy" aria-hidden="true">
            <div class="hub-card-scrim" aria-hidden="true"></div>
            <div class="hub-card-content">
                <div class="hub-card-top">
                    <span class="hub-card-num mono">01</span>
                    <?php if ($attentionCount > 0): ?>
                        <span class="hub-pill hub-pill-warn">
                            <span class="hub-pill-dot" aria-hidden="true"></span><?= $attentionCount ?> <span data-i18n-text="Needs Attention">Needs Attention</span>
                        </span>
                    <?php else: ?>
                        <span class="hub-pill hub-pill-accent">
                            <span class="hub-pill-dot" aria-hidden="true"></span><?= $activeOrderCount ?> <span data-i18n-text="Active">Active</span>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="hub-card-copy">
                    <h2 data-i18n-text="My Orders">My Orders</h2>
                    <p data-i18n-text="Open customer orders, confirm collected items, and complete deliveries.">
                        Open customer orders, confirm collected items, and complete deliveries.
                    </p>
                </div>
                <div class="hub-card-foot">
                    <a href="index.php?page=workspace" class="hub-btn hub-btn-solid" data-i18n-text="Open My Orders">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                        <span>Open My Orders</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="hub-card hub-tone-amber">
            <img class="hub-card-bg" src="assets/images/hub_rider_stores.jpg" alt="" loading="lazy" aria-hidden="true">
            <div class="hub-card-scrim" aria-hidden="true"></div>
            <div class="hub-card-content">
                <div class="hub-card-top">
                    <span class="hub-card-num mono">02</span>
                    <span class="hub-pill"><?= htmlspecialchars($area['city'] ?? 'Philippines') ?></span>
                </div>
                <div class="hub-card-copy">
                    <h2 data-i18n-text="Find Stores">Find Stores</h2>
                    <p data-i18n-text="Search local stores, bakeries, markets, or products in your selected service area.">
                        Search local stores, bakeries, markets, or products in your selected service area.
                    </p>
                </div>
                <form method="get" action="index.php" class="hub-card-search">
                    <input type="hidden" name="page" value="stores">
                    <input type="text" name="q" placeholder="Search Jollibee, bakery, pandesal..." aria-label="Search store or product">
                    <button type="submit" class="hub-btn hub-btn-solid hub-btn-sm" data-i18n-text="Search">Search</button>
                </form>
            </div>
        </div>

        <div class="hub-card hub-tone-indigo">
            <img class="hub-card-bg" src="assets/images/hub_rider_earnings.jpg" alt="" loading="lazy" aria-hidden="true">
            <div class="hub-card-scrim" aria-hidden="true"></div>
            <div class="hub-card-content">
                <div class="hub-card-top">
                    <span class="hub-card-num mono">03</span>
                    <span class="hub-pill">Quota: <?= $todayVerified ?>/<?= $dailyQuota ?></span>
                </div>
                <div class="hub-card-copy">
                    <h2 data-i18n-text="Deliveries & Earnings">Deliveries &amp; Earnings</h2>
                    <p>
                        Track linked deliveries, submit verification proof, and view today's verified payouts (&#8369;<?= number_format($todayEarnings, 2) ?>).
                    </p>
                </div>
                <div class="hub-card-foot">
                    <a href="index.php?page=deliveries" class="hub-btn hub-btn-glass" data-i18n-text="Open Deliveries">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3.3 7.3 12 12l8.7-4.7M12 22V12"/></svg>
                        <span>Open Deliveries</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Compact Active Customer Orders List -->
    <section class="card anim-in">
        <div class="ws-panel-head" style="margin-bottom:var(--s3);">
            <div>
                <h2 style="margin:0;" data-i18n-text="Active Customer Orders">Active Customer Orders</h2>
                <p class="muted" style="font-size:12.5px;margin-top:2px;" data-i18n-text="Select an order to expand items, stores, destination, and updates.">
                    Select an order to expand items, stores, destination, and updates.
                </p>
            </div>
            <a href="index.php?page=workspace" class="text-link" style="font-size:13px;" data-i18n-text="View all orders &rarr;">View all orders &rarr;</a>
        </div>

        <?php if (empty($activeOrders)): ?>
            <p class="muted" style="font-size:13px;">
                No accepted customer orders yet. Set your availability to <strong>Available</strong> above to receive and accept incoming customer requests.
            </p>
        <?php else: ?>
            <?php foreach (array_slice($activeOrders, 0, 5) as $ao): ?>
                <?php
                $pTot = (int) ($ao['product_total'] ?? 0);
                $pDone = (int) ($ao['product_done'] ?? 0);
                $uTot = (float) ($ao['units_total'] ?? 0);
                $uDone = (float) ($ao['units_collected'] ?? 0);
                $sTot = (int) ($ao['stop_total'] ?? 0);
                $sDone = (int) ($ao['stop_done'] ?? 0);
                $fmtN = static fn(float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
                if ($pTot === 0) {
                    $progText = 'No items organized yet';
                } elseif ($pTot === 1 && $uTot > 1) {
                    $progText = $fmtN($uDone) . ' of ' . $fmtN($uTot) . ' units collected';
                } else {
                    $progText = "{$pDone} of {$pTot} " . ($pTot === 1 ? 'product' : 'product types') . ' collected';
                }
                $stopText = $sTot === 0 ? 'No store stop selected' : "{$sDone} of {$sTot} store stop(s) done";
                $shortNote = mb_strimwidth((string) ($ao['original_note'] ?? ''), 0, 72, '...');
                ?>
                <div class="li">
                    <div>
                        <b><?= htmlspecialchars($ao['customer_name']) ?></b>
                        <span class="muted mono" style="font-size:12px;margin-left:6px;"><?= htmlspecialchars($ao['order_code']) ?></span>
                        <span class="st-tag st-<?= ($ao['status'] === 'Needs Attention') ? 'warn' : 'accent' ?>" style="margin-left:8px;">
                            <span class="st-dot"></span><?= htmlspecialchars($ao['status']) ?>
                        </span>
                        <small>
                            <?= htmlspecialchars($shortNote) ?>
                        </small>
                        <small class="muted">
                            <?= htmlspecialchars($progText) ?> &middot; <?= htmlspecialchars($stopText) ?> &middot; <?= date('M d, H:i', strtotime($ao['created_at'])) ?>
                        </small>
                    </div>
                    <a href="index.php?page=workspace&open=<?= (int) $ao['order_id'] ?>" class="btn alt sm" data-i18n-text="Open">Open</a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <!-- Quota, Deliveries & Verified Earnings tucked behind Progressive Disclosure -->
    <details class="card anim-in rider-more-disclosure">
        <summary class="rider-more-summary">
            <span data-i18n-text="Today's Quota, Deliveries & Earnings">Today's Quota, Deliveries &amp; Earnings</span>
            <span class="muted" style="font-size:12.5px;">
                Quota: <strong class="mono"><?= $todayVerified ?>/<?= $dailyQuota ?></strong> &middot;
                Today: <strong class="mny">P<?= number_format($todayEarnings, 2) ?></strong>
            </span>
        </summary>
        <div class="grid" style="margin-top:var(--s4);">
            <div class="s2">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--s2);">
                    <h3 style="margin:0;font-size:14px;" data-i18n-text="My Active Deliveries">My Active Deliveries</h3>
                    <a href="index.php?page=deliveries" class="text-link" style="font-size:12.5px;" data-i18n-text="Open List">Open List &rarr;</a>
                </div>
                <?php if (empty($assignedDeliveries)): ?>
                    <p class="muted" style="font-size:13px;">No active deliveries assigned right now.</p>
                <?php else: ?>
                    <?php foreach (array_slice($assignedDeliveries, 0, 5) as $d): ?>
                        <div class="li">
                            <div>
                                <b><?= htmlspecialchars($d['tracking_code']) ?> &middot; <?= htmlspecialchars($d['customer_name']) ?></b>
                                <small><span class="st-tag st-accent"><span class="st-dot"></span><?= htmlspecialchars($d['status_name']) ?></span></small>
                            </div>
                            <a href="index.php?page=deliveries&action=detail&id=<?= (int) $d['delivery_id'] ?>" class="btn alt sm">Open</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="s2">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--s2);">
                    <h3 style="margin:0;font-size:14px;" data-i18n-text="Recent Verified Earnings">Recent Verified Earnings</h3>
                    <a href="index.php?page=reports" class="text-link" style="font-size:12.5px;" data-i18n-text="View Report">View Report &rarr;</a>
                </div>
                <?php if (empty($recentVerified)): ?>
                    <p class="muted" style="font-size:13px;">No verified deliveries yet.</p>
                <?php else: ?>
                    <?php foreach ($recentVerified as $v): ?>
                        <div class="li">
                            <div>
                                <b><?= htmlspecialchars($v['tracking_code']) ?></b>
                                <small><?= htmlspecialchars($v['customer_name']) ?> &middot; <?= date('M d, Y', strtotime($v['verified_at'])) ?></small>
                            </div>
                            <span class="mny">P<?= number_format((float) $v['rate_applied'], 2) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </details>
<?php endif; ?>
