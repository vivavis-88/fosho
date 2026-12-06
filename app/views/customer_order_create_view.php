<?php
$customer = $customer ?? [];
$savedAddresses = $savedAddresses ?? [];
$availableRiders = $availableRiders ?? [];
$serviceArea = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
$deliveryRate = (float) ($deliveryRate ?? 75.00);
$taxConfig = $taxConfig ?? ['enabled' => false, 'rate_percent' => 0.0, 'label' => 'VAT'];
$defaultReceiptName = $customer['receipt_display_name'] ?: ($customer['full_name'] ?? Session::user()['full_name'] ?? '');
$defaultPay = $customer['default_payment_method'] ?? 'cash_on_delivery';
?>
<div class="customer-order-wizard">
    <form method="post" action="index.php?page=portal&action=store" id="customerOrderForm"
          data-validate="true"
          data-confirm="Submit this order request and notify available riders?"
          data-confirm-title="Confirm Order Submission"
          data-action-loader="Submitting order..."
          data-default-lat="<?= htmlspecialchars((string) ($serviceArea['center_lat'] ?? 10.9500)) ?>"
          data-default-lng="<?= htmlspecialchars((string) ($serviceArea['center_lng'] ?? 123.3000)) ?>"
          data-tile-url="<?= htmlspecialchars((string) ($tileUrl ?? Config::mapTileUrl())) ?>"
          data-tile-attr="<?= htmlspecialchars((string) ($tileAttribution ?? Config::mapTileAttribution())) ?>" novalidate>
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="_form_nonce" value="<?= htmlspecialchars($submitNonce) ?>">

        <!-- STEP 1: WHAT DO YOU NEED? -->
        <section class="card wizard-step">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">1</span>
                    <div>
                        <h2>What do you need?</h2>
                        <small class="muted">Write naturally or add specific items. Leave prices blank if you don't know them — we'll mark them "Price to be confirmed."</small>
                    </div>
                </div>
            </div>
            <div class="card-b">
                <div class="form-group" style="margin-bottom:12px;">
                    <label for="custOrderNote">Your Order Request *</label>
                    <textarea id="custOrderNote" name="original_note" rows="3" required
                              placeholder="Example: Buy 4 burgers and 2 fries from Jollibee, plus 1 pack paracetamol from Mercury Drug."></textarea>
                </div>

                <!-- Compact Expandable Popular Stores Menu (McDonald's-style clean cards, never fills the whole screen) -->
                <div class="pop-stores-wrap" style="margin-bottom:14px;">
                    <div class="pop-stores-head">
                        <span class="pop-stores-label">Popular Local Stores <small class="muted">(tap a store to browse &amp; add items)</small></span>
                        <button type="button" class="text-link small" id="popStoreCloseBtn" style="display:none;background:none;border:0;padding:0;cursor:pointer;">Collapse menu</button>
                    </div>
                    <div class="pop-stores-strip" role="tablist" aria-label="Popular stores">
                        <button type="button" class="pop-store-tab" data-pop-store="Jollibee" aria-expanded="false">
                            <span class="pop-store-dot pop-dot-jb" aria-hidden="true">J</span>
                            <span class="pop-store-meta">
                                <strong>Jollibee</strong>
                                <small>Chickenjoy &middot; Burgers &middot; Spaghetti</small>
                            </span>
                            <span class="pop-store-chev" aria-hidden="true">&#8250;</span>
                        </button>
                        <button type="button" class="pop-store-tab" data-pop-store="McDonald's" aria-expanded="false">
                            <span class="pop-store-dot pop-dot-mc" aria-hidden="true">M</span>
                            <span class="pop-store-meta">
                                <strong>McDonald's</strong>
                                <small>Chicken McDo &middot; Fries &middot; McFlurry</small>
                            </span>
                            <span class="pop-store-chev" aria-hidden="true">&#8250;</span>
                        </button>
                        <button type="button" class="pop-store-tab" data-pop-store="Chowking" aria-expanded="false">
                            <span class="pop-store-dot pop-dot-ck" aria-hidden="true">C</span>
                            <span class="pop-store-meta">
                                <strong>Chowking</strong>
                                <small>Chao Fan &middot; Lauriat &middot; Halo-Halo</small>
                            </span>
                            <span class="pop-store-chev" aria-hidden="true">&#8250;</span>
                        </button>
                    </div>
                    <div id="popStoreMenuPanel" class="pop-menu-drawer" style="display:none;">
                        <div class="pop-menu-bar">
                            <strong id="popMenuStoreTitle">Menu</strong>
                            <span class="muted small">Estimated reference prices &middot; Final receipt uses actual store cost</span>
                        </div>
                        <div id="popMenuGrid" class="pop-menu-grid"></div>
                    </div>
                </div>

                <!-- Optional Preferred Store Text Input (Simple, no store-search engine on customer panel) -->
                <div class="form-group" style="margin-bottom:12px;">
                    <label for="custPrefStoreInput">Preferred Store <small class="muted">(optional — auto-fills when you pick from Popular Stores above, or type any local shop)</small></label>
                    <input type="text" id="custPrefStoreInput" name="preferred_establishment" autocomplete="off"
                           placeholder="e.g. Jollibee, Cadiz Public Market, Mercury Drug...">
                </div>

                <div class="wizard-inline-actions" style="margin-bottom:12px;">
                    <button type="button" class="btn alt sm" id="custOrganizeBtn">Organize into items</button>
                    <button type="button" class="btn alt sm" id="custAddItemRowBtn">+ Add item manually</button>
                    <span class="muted small">Product prices are optional — empty prices stay "Price to be confirmed".</span>
                </div>

                <div id="custParsedItemsWrap" class="parsed-items-wrap" style="display:none; margin-bottom:14px;">
                    <div class="table-responsive">
                        <table class="table table-sm memolog-table" id="custItemsTable">
                            <thead>
                                <tr>
                                    <th>Product Name *</th>
                                    <th style="width:72px;">Qty *</th>
                                    <th>Description / Brand</th>
                                    <th>Preferred Store</th>
                                    <th style="width:128px;">Est. Price (Opt.)</th>
                                    <th style="width:40px;"></th>
                                </tr>
                            </thead>
                            <tbody id="custItemsBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="form-group">
                    <label for="custAdditionalInstr">Additional Instructions <small class="muted">(optional — substitutions, budget notes, gate directions)</small></label>
                    <input type="text" id="custAdditionalInstr" name="additional_instructions"
                           placeholder="e.g. Ask me before substituting; keep total under P600 if possible">
                </div>
            </div>
        </section>

        <!-- STEP 2: DELIVERY ADDRESS -->
        <section class="card wizard-step">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">2</span>
                    <div>
                        <h2>Delivery Address</h2>
                        <small class="muted">Service area: <?= htmlspecialchars($serviceArea['city'] . ', ' . $serviceArea['province'] . ', ' . $serviceArea['country_name']) ?></small>
                    </div>
                </div>
            </div>
            <div class="card-b">
                <?php if (!empty($savedAddresses)): ?>
                    <div class="saved-addr-pills" style="margin-bottom:14px;">
                        <span class="muted small" style="display:block;margin-bottom:6px;">Saved Addresses:</span>
                        <div class="saved-addr-grid">
                            <?php foreach ($savedAddresses as $sa): ?>
                                <button type="button" class="saved-addr-btn <?= !empty($sa['is_default']) ? 'is-selected' : '' ?>"
                                        data-saved-id="<?= (int) $sa['address_id'] ?>"
                                        data-formatted="<?= htmlspecialchars($sa['formatted_address']) ?>"
                                        data-street="<?= htmlspecialchars((string) ($sa['street_address'] ?? '')) ?>"
                                        data-barangay="<?= htmlspecialchars((string) ($sa['barangay'] ?? '')) ?>"
                                        data-city="<?= htmlspecialchars((string) ($sa['city_municipality'] ?? '')) ?>"
                                        data-province="<?= htmlspecialchars((string) ($sa['province'] ?? '')) ?>"
                                        data-landmarks="<?= htmlspecialchars((string) ($sa['landmarks_directions'] ?? '')) ?>"
                                        data-lat="<?= htmlspecialchars((string) ($sa['latitude'] ?? '')) ?>"
                                        data-lng="<?= htmlspecialchars((string) ($sa['longitude'] ?? '')) ?>">
                                    <strong><?= htmlspecialchars($sa['label']) ?></strong>
                                    <small><?= htmlspecialchars(mb_strimwidth((string) $sa['formatted_address'], 0, 70, '…')) ?></small>
                                </button>
                            <?php endforeach; ?>
                            <button type="button" class="saved-addr-btn" data-saved-id="0" data-formatted="">
                                <strong>+ New / One-Time Address</strong>
                                <small>Enter a different destination for this order</small>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <input type="hidden" name="saved_address_id" id="custSavedAddressId" value="">
                <input type="hidden" name="street_address" id="custStreet" value="">
                <input type="hidden" name="barangay" id="custBarangay" value="">
                <input type="hidden" name="city_municipality" id="custCity" value="<?= htmlspecialchars($serviceArea['city']) ?>">
                <input type="hidden" name="province" id="custProvince" value="<?= htmlspecialchars($serviceArea['province']) ?>">
                <input type="hidden" name="delivery_lat" id="custLat" value="">
                <input type="hidden" name="delivery_lng" id="custLng" value="">
                <input type="hidden" name="location_precision" id="custPrecision" value="manual_text">
                <input type="hidden" name="geocode_provider" id="custProvider" value="manual">

                <div class="form-group address-search-group" style="margin-bottom:10px;">
                    <label for="custDeliveryAddress">Delivery Address *</label>
                    <input type="text" id="custDeliveryAddress" name="delivery_address" required autocomplete="off"
                           placeholder="Search street, barangay, subdivision, or landmark in <?= htmlspecialchars($serviceArea['city']) ?>...">
                    <div id="custAddrSuggestions" class="addr-suggestions" style="display:none;"></div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2" style="margin-top:6px;">
                        <span class="muted small" id="custAddrStatus">Search within <?= htmlspecialchars($serviceArea['city'] . ', ' . $serviceArea['province']) ?> (Philippines)</span>
                        <button type="button" class="text-link small" id="toggleCustOrderMapBtn" style="background:none;border:0;padding:0;cursor:pointer;">
                            + Optional: Refine pin on map
                        </button>
                    </div>
                </div>

                <div id="custOrderMapWrap" style="display:none;margin-bottom:12px;">
                    <div id="custOrderMap" class="ws-mini-map"></div>
                    <div class="muted small mono" id="custPinReadout" style="margin-top:4px;">Click or drag marker to refine delivery pin</div>
                </div>

                <div class="row g-2">
                    <div class="col-md-7">
                        <div class="form-group">
                            <label for="custLandmarks">Landmark / Gate Instructions <small class="muted">(optional)</small></label>
                            <input type="text" id="custLandmarks" name="landmarks_directions" placeholder="e.g. Green gate across from chapel">
                        </div>
                    </div>
                    <div class="col-md-5 d-flex align-items-end">
                        <label class="checkbox-inline" style="margin-bottom:8px;">
                            <input type="checkbox" name="save_to_customer_profile" value="1">
                            <span>Save this address to my profile</span>
                        </label>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 3: CHOOSE A RIDER -->
        <section class="card wizard-step">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">3</span>
                    <div>
                        <h2>Choose a Rider</h2>
                        <small class="muted">Select a preferred available rider or choose Any Available Rider for fastest acceptance.</small>
                    </div>
                </div>
                <span class="pill <?= !empty($availableRiders) ? 'pill-ok' : 'pill-warn' ?>">
                    <?= count($availableRiders) ?> Available Now
                </span>
            </div>
            <div class="card-b">
                <div class="rider-select-grid">
                    <label class="rider-choice-card is-selected">
                        <input type="radio" name="rider_selection_mode" value="any_available" checked data-rider-id="0" data-rider-label="Any Available Rider">
                        <div class="rider-initials-badge any">ANY</div>
                        <div class="rider-choice-body">
                            <strong>Any Available Rider (Recommended)</strong>
                            <small class="muted">Notifies all riders currently marked Available in <?= htmlspecialchars($serviceArea['city']) ?>.</small>
                        </div>
                    </label>

                    <?php foreach ($availableRiders as $r): ?>
                        <label class="rider-choice-card">
                            <input type="radio" name="rider_selection_mode" value="preferred_rider"
                                   data-rider-id="<?= (int) $r['rider_id'] ?>"
                                   data-rider-label="<?= htmlspecialchars($r['full_name'] . ' (' . $r['rider_code'] . ')') ?>">
                            <div class="rider-initials-badge"><?= htmlspecialchars($r['initials']) ?></div>
                            <div class="rider-choice-body">
                                <strong><?= htmlspecialchars($r['full_name']) ?> <span class="muted small mono"><?= htmlspecialchars($r['rider_code']) ?></span></strong>
                                <div class="rider-choice-meta">
                                    <span class="avail-dot available">Available</span>
                                    <span><?= htmlspecialchars($r['service_area_label']) ?></span>
                                    <span><?= (int) $r['completed_total'] ?> completed</span>
                                </div>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="preferred_rider_id" id="custPreferredRiderId" value="">

                <?php if (empty($availableRiders)): ?>
                    <div class="alert-box warning" style="margin-top:12px;">
                        <span>No riders are currently marked Available. You can still submit your order — it enters the Open Pool and notifies riders as soon as they go Available.</span>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- STEP 4: REVIEW ORDER -->
        <section class="card wizard-step">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">4</span>
                    <div>
                        <h2>Review Order</h2>
                        <small class="muted">Confirm your request, destination, payment preference, and preliminary estimate before submitting.</small>
                    </div>
                </div>
            </div>
            <div class="card-b">
                <div class="row g-3">
                    <div class="col-md-7">
                        <div class="review-summary-card" style="margin-bottom:14px;">
                            <div class="est-head">ORDER SUMMARY PREVIEW</div>
                            <div class="review-line"><span>Request Note</span><strong id="revNote">Enter what you need in Step 1</strong></div>
                            <div class="review-line"><span>Items &amp; Stores</span><span id="revItems" class="muted">Auto-organized from your note</span></div>
                            <div class="review-line"><span>Delivery Address</span><strong id="revAddress">Enter delivery address in Step 2</strong></div>
                            <div class="review-line"><span>Rider Choice</span><strong id="revRider">Any Available Rider</strong></div>
                            <div class="review-line">
                                <span>Name on Receipt</span>
                                <span>
                                    <strong id="revReceiptName"><?= htmlspecialchars($defaultReceiptName) ?></strong>
                                    <button type="button" class="text-link small" id="toggleOrderReceiptName" style="margin-left:6px;background:none;border:0;padding:0;cursor:pointer;">Customize</button>
                                </span>
                            </div>
                        </div>

                        <div id="orderReceiptNameWrap" class="form-group" style="display:none;margin-bottom:12px;">
                            <label for="custReceiptDisplayName">Custom Receipt Display Name <small class="muted">(optional override for this order only)</small></label>
                            <input type="text" id="custReceiptDisplayName" name="receipt_display_name"
                                   value="<?= htmlspecialchars($defaultReceiptName) ?>" maxlength="120">
                        </div>

                        <div class="row g-2" style="margin-bottom:12px;">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="custPaymentMethod">Payment Preference</label>
                                    <select id="custPaymentMethod" name="payment_method">
                                        <option value="cash_on_delivery" <?= $defaultPay === 'cash_on_delivery' ? 'selected' : '' ?>>Cash on Delivery (COD)</option>
                                        <option value="advance_payment" <?= $defaultPay === 'advance_payment' ? 'selected' : '' ?>>Advance Payment (GCash / Bank Ref)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="custMaxSpend">Optional Spending Limit (&#8369;) <small class="muted">(optional)</small></label>
                                    <input type="number" step="0.01" min="0" id="custMaxSpend" name="max_spending_limit" placeholder="e.g. 500.00 (no limit if blank)">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="custSubPref">If an Item Is Unavailable</label>
                                    <select id="custSubPref" name="substitution_preference">
                                        <?php foreach (CustomerOrder::SUBSTITUTION_PREFERENCES as $subKey => $subLabel): ?>
                                            <option value="<?= htmlspecialchars($subKey) ?>"><?= htmlspecialchars($subLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="custEstBudget">Optional Budget Estimate (&#8369;) <small class="muted">(leave blank if unknown)</small></label>
                                    <input type="number" step="0.01" min="0" id="custEstBudget" name="estimated_purchase_total" placeholder="Leave blank if unknown">
                                </div>
                            </div>
                        </div>

                        <div id="custAdvancePayFields" class="row g-2" style="display:<?= $defaultPay === 'advance_payment' ? 'flex' : 'none' ?>;">
                            <div class="col-sm-7">
                                <div class="form-group">
                                    <label for="custPayRef">Payment Reference No.</label>
                                    <input type="text" id="custPayRef" name="payment_reference" placeholder="e.g. GCASH-928374615">
                                </div>
                            </div>
                            <div class="col-sm-5">
                                <div class="form-group">
                                    <label for="custAdvAmt">Amount Sent (P)</label>
                                    <input type="number" step="0.01" min="0" id="custAdvAmt" name="advance_amount_paid" placeholder="0.00">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-5">
                        <div class="estimate-summary-box"
                             data-delivery-fee="<?= number_format($deliveryRate, 2, '.', '') ?>"
                             data-tax-enabled="<?= !empty($taxConfig['enabled']) ? '1' : '0' ?>"
                             data-tax-rate="<?= number_format((float) $taxConfig['rate_percent'], 2, '.', '') ?>">
                            <div class="est-head">PRELIMINARY ESTIMATE</div>
                            <div class="est-row">
                                <span>Items Subtotal</span>
                                <strong id="estItemsAmt">Price to be confirmed</strong>
                            </div>
                            <div class="est-row">
                                <span>Delivery / Service Fee</span>
                                <strong class="mono">P<?= number_format($deliveryRate, 2) ?></strong>
                            </div>
                            <?php if (!empty($taxConfig['enabled'])): ?>
                            <div class="est-row">
                                <span><?= htmlspecialchars($taxConfig['label']) ?> (<?= number_format((float) $taxConfig['rate_percent'], 2) ?>%)</span>
                                <strong id="estTaxAmt">To be confirmed</strong>
                            </div>
                            <?php endif; ?>
                            <div class="est-row est-total">
                                <span>Estimated Total</span>
                                <strong id="estGrandTotal">P<?= number_format($deliveryRate, 2) ?> + items TBC</strong>
                            </div>
                            <small class="muted" style="display:block;margin-top:8px;">
                                Unknown prices are never treated as P0.00. Your rider will record actual purchase prices and notify you if prices exceed your estimate.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 5: SUBMIT ORDER -->
        <section class="card wizard-step">
            <div class="card-b d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="step-title">
                    <span class="step-num">5</span>
                    <div>
                        <h2 style="margin:0;font-size:16px;">Ready to Submit?</h2>
                        <small class="muted">We'll generate your order reference, issue a Preliminary Order Summary, and alert your rider right away.</small>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="index.php?page=portal" class="btn alt">Cancel</a>
                    <button type="submit" class="btn btn-primary-cta">
                        <span>Submit Order</span>
                        <svg class="i-sm btn-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
                    </button>
                </div>
            </div>
        </section>
    </form>
</div>
