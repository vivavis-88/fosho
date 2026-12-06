<?php
$activeOrderId = (int) ($preselectedOrderId ?? 0);
if ($activeOrderId <= 0 && !empty($activeOrders)) {
    $activeOrderId = (int) $activeOrders[0]['order_id'];
}
$area = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
$areaLabel = trim(($area['city'] ?? 'Cadiz City') . ', ' . ($area['province'] ?? 'Negros Occidental') . ', ' . ($area['country_name'] ?? 'Philippines'), ', ');
?>

<!-- Rider-Only Modern Store Search & Live Route Guide -->
<section class="card anim-in store-search-bar-card"
         id="storeDiscoveryRoot"
         data-tile-url="https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png"
         data-tile-fallback="<?= htmlspecialchars($tileUrl) ?>"
         data-tile-attr="&copy; OpenStreetMap &copy; CARTO"
         data-default-lat="<?= htmlspecialchars((string) $defaultLat) ?>"
         data-default-lng="<?= htmlspecialchars((string) $defaultLng) ?>"
         data-overpass-enabled="<?= !empty($overpassEnabled) ? '1' : '0' ?>"
         data-service-area="<?= htmlspecialchars($areaLabel) ?>"
         data-order-id="<?= $activeOrderId ?>">

    <div class="store-top-bar">
        <div class="store-top-title">
            <h2 style="margin:0;">Find Store &amp; Route Guide</h2>
            <span class="muted small">
                <?= htmlspecialchars($area['city'] . ', ' . $area['province']) ?>
                (&le; <?= (int) round((float) ($area['radius_km'] ?? 15)) ?> km)
                &middot; <span class="mono" id="mapCoordsReadout"><?= number_format((float) $defaultLat, 4) ?>, <?= number_format((float) $defaultLng, 4) ?></span>
            </span>
        </div>
        <div class="btns">
            <button type="button" class="btn alt sm" id="btnUseGps" title="Track your live rider GPS location to measure distance to stores">Use Rider GPS</button>
            <button type="button" class="btn alt sm" id="toggleCityDrawerBtn">Change City</button>
            <button type="button" class="btn sm" id="toggleAddStoreBtn">+ Add Store</button>
        </div>
    </div>

    <!-- Clean Single-Row Search Bar (Fills full width, zero recommendation chip clutter) -->
    <form method="get" action="index.php" class="store-clean-search-form" id="storeSearchForm">
        <input type="hidden" name="page" value="stores">
        <input type="hidden" name="lat" id="searchLat" value="<?= htmlspecialchars((string) ($filters['lat'] ?? '')) ?>">
        <input type="hidden" name="lng" id="searchLng" value="<?= htmlspecialchars((string) ($filters['lng'] ?? '')) ?>">

        <div class="ws-addr-search-wrap store-search-grow">
            <input type="text" name="q" id="storeSearchQ"
                   value="<?= htmlspecialchars($filters['q'] ?? '') ?>"
                   placeholder="Search store or product in <?= htmlspecialchars($area['city'] ?? 'your area') ?> (e.g. Jollibee, Bakery, Pharmacy)..."
                   autocomplete="off"
                   aria-label="Search store or product">
            <div id="storeAutocompleteList" class="ws-autocomplete-list" style="display:none;" role="listbox" aria-label="Store suggestions"></div>
        </div>

        <?php if (!empty($activeOrders)): ?>
            <select name="order_id" id="storeActiveOrderSel" class="f store-order-select" aria-label="Active customer order">
                <?php foreach ($activeOrders as $ao): ?>
                    <option value="<?= (int) $ao['order_id'] ?>" <?= ($activeOrderId === (int) $ao['order_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($ao['order_code']) ?> — <?= htmlspecialchars($ao['customer_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <button type="submit" class="btn" id="btnSearchStoreSubmit">Search</button>
        <?php if (!empty($filters['q'])): ?>
            <a href="index.php?page=stores<?= $activeOrderId > 0 ? '&order_id=' . $activeOrderId : '' ?>" class="btn alt">Clear</a>
        <?php endif; ?>
    </form>

    <!-- Collapsible City Switcher (Zero wasted vertical space when closed) -->
    <div id="citySwitcherDrawer" class="is-collapsed" style="margin-top:10px;padding-top:10px;border-top:1px solid var(--line);">
        <form method="post" action="index.php?page=stores&action=setServiceArea" class="ws-quick-row">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="return_to" value="stores">
            <select name="preset_city" class="f" style="min-width:190px;max-width:250px;">
                <option value="">— Choose Philippine City —</option>
                <?php foreach (($cityPresets ?? Setting::PH_CITY_PRESETS) as $cName => $cMeta): ?>
                    <option value="<?= htmlspecialchars($cName) ?>" <?= (strcasecmp((string) ($area['city'] ?? ''), $cName) === 0) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cName . ' (' . $cMeta['province'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="custom_city" placeholder="Or type PH municipality..." style="max-width:200px;">
            <input type="text" name="custom_province" placeholder="Province (optional)" style="max-width:165px;">
            <button type="submit" class="btn sm">Switch City</button>
            <?php if (($area['source'] ?? '') === 'rider_selected'): ?>
                <button type="submit" name="reset_default" value="1" class="btn alt sm">Reset Default</button>
            <?php endif; ?>
        </form>
    </div>

    <div id="storeDiscoveryNotice" class="muted small" role="status" aria-live="polite" style="margin-top:6px;"></div>
</section>

<!-- Manual Establishment Entry Drawer -->
<section class="card anim-in is-collapsed" id="addStorePanel">
    <div class="ws-panel-head" style="margin-bottom:12px;">
        <div>
            <h2 style="margin:0;">Add Store Manually</h2>
            <p class="muted small">Add any local bakery, stall, or sari-sari store not listed in search.</p>
        </div>
        <button type="button" class="btn alt sm" id="closeAddStoreBtn">Close</button>
    </div>

    <form method="post" action="index.php?page=stores&action=createStore" data-validate="true" novalidate>
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="order_id" id="manualStoreOrderId" value="<?= $activeOrderId ?>">
        <input type="hidden" name="external_place_id" id="manualExtPlaceId" value="">
        <input type="hidden" name="latitude" id="store_lat" value="">
        <input type="hidden" name="longitude" id="store_lng" value="">
        <input type="hidden" name="info_source" value="<?= Session::isAdmin() ? 'merchant_catalog' : 'rider_manual' ?>">

        <div class="form-grid">
            <div class="form-group">
                <label for="store_name">Store Name *</label>
                <input type="text" id="store_name" name="name" placeholder="e.g. Tinong's Bakery" data-label="Store name" required>
            </div>
            <div class="form-group">
                <label for="store_category">Category *</label>
                <select id="store_category" name="category" class="f">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="store_address">Address / Landmark *</label>
                <input type="text" id="store_address" name="address" placeholder="Street or barangay in <?= htmlspecialchars($area['city'] ?? '') ?>" data-label="Address" required>
            </div>
            <div class="form-group">
                <label for="store_locality">City / Municipality</label>
                <input type="text" id="store_locality" name="locality" value="<?= htmlspecialchars($area['city'] ?? '') ?>">
            </div>
        </div>
        <div class="btns" style="margin-top:12px;">
            <button type="submit" class="btn sm">Save &amp; Use Store</button>
        </div>
    </form>
</section>

<!-- Full-Bleed Balanced Split: Store Results (LEFT) + Modern Location Tracking & Route Map (RIGHT) -->
<div class="store-split-modern anim-in">
    <!-- Left: Compact Results Column -->
    <div class="card store-results-col">
        <div class="store-col-head">
            <h3 style="margin:0;">Stores in <?= htmlspecialchars($area['city'] ?? '') ?></h3>
            <span class="muted small" id="localStoreCount"><?= count($stores) ?> found</span>
        </div>

        <div class="store-results-scroll" id="localStoreList">
            <?php if (empty($stores)): ?>
                <div class="store-empty-hint" id="localEmptyHint">
                    No saved directory matches yet. Search above to pinpoint mapped branches automatically or click <strong>+ Add Store</strong>.
                </div>
            <?php else: ?>
                <?php foreach ($stores as $idx => $st): ?>
                    <?php
                    $estId = (int) $st['establishment_id'];
                    $isSelected = ($selectedStore && (int) $selectedStore['establishment_id'] === $estId) || (!$selectedStore && $idx === 0 && !empty($filters['q']));
                    ?>
                    <div class="store-list-row js-store-pin-row <?= $isSelected ? 'is-selected' : '' ?>"
                         data-store-lat="<?= htmlspecialchars((string) ($st['latitude'] ?? '')) ?>"
                         data-store-lng="<?= htmlspecialchars((string) ($st['longitude'] ?? '')) ?>"
                         data-store-name="<?= htmlspecialchars($st['name']) ?>"
                         data-store-address="<?= htmlspecialchars($st['address']) ?>"
                         data-store-cat="<?= htmlspecialchars($st['category']) ?>"
                         data-store-id="<?= $estId ?>">
                        <div class="store-row-main">
                            <div class="store-row-title">
                                <strong><?= htmlspecialchars($st['name']) ?></strong>
                                <?php if (isset($st['distance_km']) && $st['distance_km'] !== null): ?>
                                    <span class="store-dist-badge mono"><?= htmlspecialchars((string) $st['distance_km']) ?> km</span>
                                <?php endif; ?>
                            </div>
                            <div class="muted small"><?= htmlspecialchars($st['category']) ?> &middot; <?= htmlspecialchars($st['address']) ?></div>
                        </div>
                        <div class="store-row-actions">
                            <button type="button" class="btn alt sm js-guide-btn" title="Show route guide on map">Route</button>
                            <?php if ($activeOrderId > 0): ?>
                                <form method="post" action="index.php?page=stores&action=attachToOrder" class="ws-inline-form">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="establishment_id" value="<?= $estId ?>">
                                    <input type="hidden" name="order_id" value="<?= $activeOrderId ?>">
                                    <input type="hidden" name="go_workspace" value="1">
                                    <button type="submit" class="btn sm">Use</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Live Mapped Branches from Search (auto-populated & auto-pinpointed on search) -->
        <div id="externalPlacesSection" class="store-ext-wrap" style="display:none;">
            <div class="store-col-head" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--line);">
                <h3 style="margin:0;">Mapped Branches</h3>
                <span class="muted small"><?= htmlspecialchars($area['city'] . ', PH') ?></span>
            </div>
            <div id="externalPlacesList" class="store-results-scroll"></div>
        </div>
    </div>

    <!-- Right: Modern Location Tracking & Distance Route Guide Map (Picture 3 style) -->
    <div class="card store-tracker-card" id="storeMapCard">
        <div class="tracker-map-stage">
            <div id="storeMap" class="tracker-map-canvas" aria-label="Live store location and route guide map"></div>

            <!-- Floating Top Pill (Location Tracking header + Live GPS indicator) -->
            <div class="tracker-hud-top">
                <div class="tracker-hud-pill">
                    <span class="tracker-live-dot" id="trackerLiveDot"></span>
                    <span id="trackerModeLabel">Location Tracking</span>
                </div>
                <button type="button" class="tracker-hud-btn" id="btnRecenterRoute" title="Fit rider and store route">Fit Route</button>
            </div>

            <!-- Floating Bottom Route Guide Card (Distance, ETA & Target Store) -->
            <div class="tracker-hud-bottom" id="trackerRouteCard" style="display:none;">
                <div class="tracker-route-info">
                    <div class="tracker-route-kicker" id="trackerRouteKicker">ROUTE GUIDE TO STORE</div>
                    <strong class="tracker-route-name" id="trackerStoreName">—</strong>
                    <div class="tracker-route-addr" id="trackerStoreAddr">—</div>
                </div>
                <div class="tracker-route-metrics">
                    <div class="tracker-metric">
                        <span class="tracker-metric-val mono" id="trackerDistVal">—</span>
                        <span class="tracker-metric-lbl">Distance</span>
                    </div>
                    <div class="tracker-metric">
                        <span class="tracker-metric-val mono" id="trackerEtaVal">—</span>
                        <span class="tracker-metric-lbl">Est. Time</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
