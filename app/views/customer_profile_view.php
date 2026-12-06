<?php
$customer = $customer ?? [];
$userAccount = $userAccount ?? [];
$addresses = $addresses ?? [];
$serviceArea = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'center_lat' => 10.9500, 'center_lng' => 123.3000];
$activeTab = $activeTab ?? 'profile';
$tileUrl = $tileUrl ?? Config::mapTileUrl();
$tileAttribution = $tileAttribution ?? Config::mapTileAttribution();
?>

<div class="profile-shell anim-in">
    <!-- Three Focused Sections (Part 13: never display every form simultaneously) -->
    <nav class="profile-tabs" role="tablist" aria-label="Profile sections">
        <a href="index.php?page=portal&action=profile&tab=profile"
           class="profile-tab <?= $activeTab === 'profile' ? 'is-active' : '' ?>" role="tab" aria-selected="<?= $activeTab === 'profile' ? 'true' : 'false' ?>">
            <span data-i18n-text="Personal Profile">Personal Profile</span>
        </a>
        <a href="index.php?page=portal&action=profile&tab=addresses"
           class="profile-tab <?= $activeTab === 'addresses' ? 'is-active' : '' ?>" role="tab" aria-selected="<?= $activeTab === 'addresses' ? 'true' : 'false' ?>">
            <span data-i18n-text="Saved Addresses">Saved Addresses</span>
            <span class="profile-tab-badge"><?= count($addresses) ?></span>
        </a>
        <a href="index.php?page=portal&action=profile&tab=security"
           class="profile-tab <?= $activeTab === 'security' ? 'is-active' : '' ?>" role="tab" aria-selected="<?= $activeTab === 'security' ? 'true' : 'false' ?>">
            <span data-i18n-text="Security & Recovery">Security &amp; Recovery</span>
        </a>
    </nav>

    <?php if ($activeTab === 'profile'): ?>
    <!-- SECTION 1: PERSONAL PROFILE -->
    <section class="card">
        <div class="card-h">
            <div>
                <h2 data-i18n-text="Personal Profile">Personal Profile</h2>
                <div class="muted small">
                    Customer Ref: <span class="mono"><?= htmlspecialchars($customer['customer_code'] ?? '—') ?></span>
                    <?php if (!empty($customer['username'])): ?>
                        &middot; Username: <span class="mono">@<?= htmlspecialchars($customer['username']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="card-b">
            <form method="post" action="index.php?page=portal&action=updateProfile">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div class="form-grid" style="margin-bottom:16px;">
                    <div class="form-group">
                        <label for="profName">Full Name *</label>
                        <input type="text" id="profName" name="full_name" value="<?= htmlspecialchars($customer['full_name'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="profReceiptName">Receipt Display Name</label>
                        <input type="text" id="profReceiptName" name="receipt_display_name"
                               value="<?= htmlspecialchars($customer['receipt_display_name'] ?? $customer['full_name'] ?? '') ?>"
                               maxlength="120" placeholder="Personal, household, or business name">
                        <small class="muted">Applies to new receipts only. Issued receipts remain preserved snapshots.</small>
                    </div>

                    <div class="form-group">
                        <label for="profContact">Contact Number *</label>
                        <input type="text" id="profContact" name="contact_no" value="<?= htmlspecialchars($customer['contact_no'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="profEmail">Email Address <small class="muted">(Optional)</small></label>
                        <input type="email" id="profEmail" name="email" value="<?= htmlspecialchars((string) ($customer['email'] ?? '')) ?>" placeholder="Optional — leave blank if none">
                    </div>

                    <div class="form-group full">
                        <label for="profPay">Default Payment Preference</label>
                        <select id="profPay" name="default_payment_method" class="f" style="max-width:360px;">
                            <option value="cash_on_delivery" <?= ($customer['default_payment_method'] ?? '') === 'cash_on_delivery' ? 'selected' : '' ?>>Cash on Delivery (COD)</option>
                            <option value="advance_payment" <?= ($customer['default_payment_method'] ?? '') === 'advance_payment' ? 'selected' : '' ?>>Advance Payment (GCash / Bank Ref)</option>
                        </select>
                    </div>
                </div>

                <div class="btns">
                    <button type="submit" class="btn">Save Profile</button>
                </div>
            </form>
        </div>
    </section>

    <?php require BASE_PATH . '/app/views/layout/preferences_card.php'; ?>

    <?php elseif ($activeTab === 'addresses'): ?>
    <!-- SECTION 2: SAVED ADDRESSES + FOCUSED ADD-ADDRESS DRAWER -->
    <section class="card">
        <div class="card-h">
            <div>
                <h2 data-i18n-text="Saved Addresses">Saved Addresses (<?= count($addresses) ?>)</h2>
                <div class="muted small">Service area: <?= htmlspecialchars($serviceArea['city'] . ', ' . $serviceArea['province']) ?>, Philippines</div>
            </div>
            <button type="button" class="btn sm" id="openAddrDrawerBtn" data-i18n-text="+ Add New Address">+ Add New Address</button>
        </div>
        <div class="card-b">
            <?php if (empty($addresses)): ?>
                <div class="ws-empty">
                    <p class="muted" style="margin-bottom:12px;">No saved addresses yet. Add your home, workplace, or frequent destination for faster checkout.</p>
                    <button type="button" class="btn sm" id="openAddrDrawerEmptyBtn">+ Add Address</button>
                </div>
            <?php else: ?>
                <div class="saved-addr-manage-list">
                    <?php foreach ($addresses as $addr): ?>
                        <div class="saved-addr-manage-row">
                            <div style="min-width:0;flex:1 1 260px;">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <strong><?= htmlspecialchars($addr['label']) ?></strong>
                                    <?php if (!empty($addr['is_default'])): ?><span class="pill pill-ok">Default</span><?php endif; ?>
                                </div>
                                <div class="small" style="margin-top:3px;"><?= htmlspecialchars($addr['formatted_address']) ?></div>
                                <?php if (!empty($addr['landmarks_directions'])): ?>
                                    <div class="muted small">Landmark: <?= htmlspecialchars($addr['landmarks_directions']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="btns">
                                <?php if (empty($addr['is_default'])): ?>
                                    <form method="post" action="index.php?page=portal&action=setDefaultAddress" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="address_id" value="<?= (int) $addr['address_id'] ?>">
                                        <button type="submit" class="btn alt sm">Set Default</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="index.php?page=portal&action=deleteAddress" style="margin:0;"
                                      data-confirm="Remove this saved address from your address book?"
                                      data-confirm-title="Remove Address">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="address_id" value="<?= (int) $addr['address_id'] ?>">
                                    <button type="submit" class="btn red sm">Remove</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Focused Add Address Modal / Drawer -->
    <div class="addr-drawer-overlay" id="addrDrawerOverlay" role="dialog" aria-modal="true" aria-labelledby="addrDrawerTitle">
        <div class="addr-drawer-card">
            <div class="card-h">
                <div>
                    <h2 id="addrDrawerTitle">Add Saved Address</h2>
                    <div class="muted small">Search within <?= htmlspecialchars($serviceArea['city'] . ', ' . $serviceArea['province']) ?> (Philippines)</div>
                </div>
                <button type="button" class="btn alt sm" id="closeAddrDrawerBtn">Close</button>
            </div>
            <form method="post" action="index.php?page=portal&action=saveAddress">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="latitude" id="profAddrLat" value="">
                <input type="hidden" name="longitude" id="profAddrLng" value="">
                <input type="hidden" name="street_address" id="profAddrStreet" value="">

                <div class="form-grid" style="margin-bottom:12px;">
                    <div class="form-group">
                        <label for="addrLbl">Address Label *</label>
                        <input type="text" id="addrLbl" name="label" value="Home" placeholder="Home, Work, Mom's House" required>
                    </div>
                    <div class="form-group">
                        <label for="addrBrgy">Barangay</label>
                        <input type="text" id="addrBrgy" name="barangay" placeholder="e.g. Zone 1">
                    </div>
                    <div class="form-group full address-search-group">
                        <label for="addrFull">Searchable Delivery Address *</label>
                        <input type="text" id="addrFull" name="formatted_address" required autocomplete="off"
                               placeholder="Search street, barangay, subdivision, or landmark in <?= htmlspecialchars($serviceArea['city']) ?>...">
                        <div id="profAddrSuggestions" class="addr-suggestions" style="display:none;"></div>
                    </div>
                    <div class="form-group">
                        <label for="addrCity">City / Municipality</label>
                        <input type="text" id="addrCity" name="city_municipality" value="<?= htmlspecialchars($serviceArea['city']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="addrProv">Province</label>
                        <input type="text" id="addrProv" name="province" value="<?= htmlspecialchars($serviceArea['province']) ?>">
                    </div>
                    <div class="form-group full">
                        <label for="addrLand">Landmark / Delivery Instructions (Optional)</label>
                        <input type="text" id="addrLand" name="landmarks_directions" placeholder="e.g. Blue gate beside bakery">
                    </div>
                </div>

                <div style="margin-bottom:12px;">
                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap" style="margin-bottom:6px;">
                        <button type="button" class="text-link small" id="toggleProfMapBtn" style="background:none;border:0;padding:0;cursor:pointer;">
                            + Optional: Refine pin on map
                        </button>
                        <span class="muted small mono" id="profPinReadout"></span>
                    </div>
                    <div id="profAddrMapWrap" style="display:none;">
                        <div id="profAddrMap" class="ws-mini-map"></div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2" style="padding-top:10px;border-top:1px solid var(--line);">
                    <label class="checkbox-inline">
                        <input type="checkbox" name="is_default" value="1">
                        <span>Set as default address</span>
                    </label>
                    <div class="btns">
                        <button type="button" class="btn alt sm" id="cancelAddrDrawerBtn">Cancel</button>
                        <button type="submit" class="btn sm">Save Address</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function(){
        var overlay = document.getElementById('addrDrawerOverlay');
        var openBtns = [document.getElementById('openAddrDrawerBtn'), document.getElementById('openAddrDrawerEmptyBtn')];
        var closeBtns = [document.getElementById('closeAddrDrawerBtn'), document.getElementById('cancelAddrDrawerBtn')];
        function openDrawer(){ if(overlay){ overlay.classList.add('is-open'); document.getElementById('addrFull')?.focus(); } }
        function closeDrawer(){ if(overlay) overlay.classList.remove('is-open'); }
        openBtns.forEach(function(b){ b?.addEventListener('click', openDrawer); });
        closeBtns.forEach(function(b){ b?.addEventListener('click', closeDrawer); });
        overlay?.addEventListener('click', function(e){ if(e.target === overlay) closeDrawer(); });

        var addrIn = document.getElementById('addrFull');
        var sugg = document.getElementById('profAddrSuggestions');
        var latIn = document.getElementById('profAddrLat');
        var lngIn = document.getElementById('profAddrLng');
        var pinOut = document.getElementById('profPinReadout');
        var mapWrap = document.getElementById('profAddrMapWrap');
        var mapBtn = document.getElementById('toggleProfMapBtn');
        var profMap = null, profMarker = null;
        var defLat = <?= json_encode((float) ($serviceArea['center_lat'] ?? 10.9500)) ?>;
        var defLng = <?= json_encode((float) ($serviceArea['center_lng'] ?? 123.3000)) ?>;

        function showProfMap(lat, lng) {
            if (!mapWrap || !window.L) return;
            mapWrap.style.display = 'block';
            var la = !isNaN(lat) ? lat : defLat;
            var ln = !isNaN(lng) ? lng : defLng;
            if (!profMap) {
                profMap = L.map('profAddrMap').setView([la, ln], 15);
                L.tileLayer(<?= json_encode($tileUrl) ?>, { attribution: <?= json_encode($tileAttribution) ?>, maxZoom: 19 }).addTo(profMap);
                profMap.on('click', function(ev){ setProfPin(ev.latlng.lat, ev.latlng.lng); });
            }
            setTimeout(function(){ profMap.invalidateSize(); }, 160);
            if (!isNaN(lat) && !isNaN(lng)) setProfPin(lat, lng);
        }
        function setProfPin(lat, lng) {
            latIn.value = lat.toFixed(6);
            lngIn.value = lng.toFixed(6);
            if (pinOut) pinOut.textContent = 'Pin: ' + lat.toFixed(5) + ', ' + lng.toFixed(5);
            if (profMap && window.L) {
                if (!profMarker) {
                    profMarker = L.marker([lat, lng], { draggable: true }).addTo(profMap);
                    profMarker.on('dragend', function(){
                        var p = profMarker.getLatLng();
                        latIn.value = p.lat.toFixed(6);
                        lngIn.value = p.lng.toFixed(6);
                        if (pinOut) pinOut.textContent = 'Pin: ' + p.lat.toFixed(5) + ', ' + p.lng.toFixed(5);
                    });
                } else { profMarker.setLatLng([lat, lng]); }
                profMap.setView([lat, lng], 16);
            }
        }
        mapBtn?.addEventListener('click', function(){
            if (mapWrap.style.display === 'none') showProfMap(parseFloat(latIn.value), parseFloat(lngIn.value));
            else mapWrap.style.display = 'none';
        });

        var t = null;
        addrIn?.addEventListener('input', function(){
            clearTimeout(t);
            var q = addrIn.value.trim();
            if (q.length < 2) { sugg.style.display = 'none'; return; }
            t = setTimeout(function(){
                fetch('index.php?page=stores&action=geocodeJson&q=' + encodeURIComponent(q))
                    .then(function(r){ return r.json(); })
                    .then(function(data){
                        if (!data || !data.ok || !Array.isArray(data.results) || !data.results.length) {
                            sugg.style.display = 'none'; return;
                        }
                        sugg.innerHTML = '';
                        data.results.forEach(function(item){
                            var b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'addr-suggestion-item';
                            b.textContent = item.formatted_address || item.display_name || '';
                            b.addEventListener('click', function(){
                                addrIn.value = item.formatted_address || item.display_name || '';
                                document.getElementById('profAddrStreet').value = item.street_address || '';
                                if (item.barangay) document.getElementById('addrBrgy').value = item.barangay;
                                if (item.city_municipality) document.getElementById('addrCity').value = item.city_municipality;
                                if (item.province) document.getElementById('addrProv').value = item.province;
                                sugg.style.display = 'none';
                                var la = parseFloat(item.lat || item.latitude);
                                var ln = parseFloat(item.lng || item.longitude);
                                if (!isNaN(la) && !isNaN(ln)) showProfMap(la, ln);
                            });
                            sugg.appendChild(b);
                        });
                        sugg.style.display = 'block';
                    }).catch(function(){ sugg.style.display = 'none'; });
            }, 340);
        });
        document.addEventListener('click', function(e){
            if (sugg && !sugg.contains(e.target) && e.target !== addrIn) sugg.style.display = 'none';
        });
    })();
    </script>

    <?php else: ?>
    <!-- SECTION 3: SECURITY & ACCOUNT RECOVERY -->
    <section class="card">
        <div class="card-h">
            <div>
                <h2>Account Recovery Question</h2>
                <div class="muted small">Allows secure password reset even if you registered without an email address.</div>
            </div>
        </div>
        <div class="card-b">
            <form method="post" action="index.php?page=portal&action=updateSecurity">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="security_action" value="recovery">
                <div class="form-grid" style="margin-bottom:14px;">
                    <div class="form-group">
                        <label for="profRq">Recovery Question</label>
                        <select id="profRq" name="recovery_question" class="f">
                            <?php foreach (User::RECOVERY_QUESTIONS as $qOpt): ?>
                                <option value="<?= htmlspecialchars($qOpt) ?>" <?= (($userAccount['recovery_question'] ?? '') === $qOpt) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($qOpt) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="profRa">New Recovery Answer *</label>
                        <input type="text" id="profRa" name="recovery_answer" placeholder="Enter your memorable answer" autocomplete="off" required>
                    </div>
                </div>
                <button type="submit" class="btn sm">Update Recovery Question</button>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-h">
            <div>
                <h2>Change Password</h2>
                <div class="muted small">Keep your account protected with a strong password (8+ characters).</div>
            </div>
        </div>
        <div class="card-b">
            <form method="post" action="index.php?page=portal&action=updateSecurity">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="security_action" value="password">
                <div class="form-grid" style="margin-bottom:14px;">
                    <div class="form-group full" style="max-width:360px;">
                        <label for="curPw">Current Password *</label>
                        <input type="password" id="curPw" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="form-group">
                        <label for="newPw">New Password * <small class="muted">(8+ characters)</small></label>
                        <input type="password" id="newPw" name="new_password" autocomplete="new-password" minlength="8" required>
                    </div>
                    <div class="form-group">
                        <label for="confPw">Confirm New Password *</label>
                        <input type="password" id="confPw" name="confirm_password" autocomplete="new-password" minlength="8" required>
                    </div>
                </div>
                <div class="btns">
                    <button type="submit" class="btn sm">Update Password</button>
                    <a href="index.php?page=account" class="btn alt sm">Manage Passkeys</a>
                </div>
            </form>
        </div>
    </section>
    <?php endif; ?>
</div>
