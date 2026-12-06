(function () {
    'use strict';

    var formEl = document.getElementById('customerOrderForm');
    if (!formEl) return;

    var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    var savedBtns = document.querySelectorAll('.saved-addr-btn');
    var noteInput = document.getElementById('custOrderNote');
    var prefStoreInput = document.getElementById('custPrefStoreInput');
    var addrInput = document.getElementById('custDeliveryAddress');
    var savedIdInput = document.getElementById('custSavedAddressId');
    var streetInput = document.getElementById('custStreet');
    var brgyInput = document.getElementById('custBarangay');
    var cityInput = document.getElementById('custCity');
    var provInput = document.getElementById('custProvince');
    var landInput = document.getElementById('custLandmarks');
    var latInput = document.getElementById('custLat');
    var lngInput = document.getElementById('custLng');
    var precInput = document.getElementById('custPrecision');
    var itemsWrap = document.getElementById('custParsedItemsWrap');
    var itemsBody = document.getElementById('custItemsBody');
    var estBox = document.querySelector('.estimate-summary-box');
    var budgetInput = document.getElementById('custEstBudget');
    var recNameInput = document.getElementById('custReceiptDisplayName');

    function updateReviewPreview() {
        var revNote = document.getElementById('revNote');
        var revItems = document.getElementById('revItems');
        var revAddr = document.getElementById('revAddress');
        var revRec = document.getElementById('revReceiptName');

        if (revNote) {
            var nt = (noteInput?.value || '').trim();
            revNote.textContent = nt ? (nt.length > 100 ? nt.slice(0, 100) + '…' : nt) : 'Enter what you need in Step 1';
        }
        if (revAddr) {
            var ad = (addrInput?.value || '').trim();
            revAddr.textContent = ad || 'Enter delivery address in Step 2';
        }
        if (revRec && recNameInput) {
            revRec.textContent = recNameInput.value.trim() || 'Default account name';
        }
        if (revItems) {
            var rows = itemsBody ? itemsBody.querySelectorAll('tr') : [];
            var summary = [];
            rows.forEach(function (tr) {
                var n = (tr.querySelector('[name="item_name[]"]')?.value || '').trim();
                var q = (tr.querySelector('[name="item_qty[]"]')?.value || '1').trim();
                var st = (tr.querySelector('[name="item_store[]"]')?.value || '').trim();
                var pr = (tr.querySelector('[name="item_est_price[]"]')?.value || '').trim();
                if (n) {
                    summary.push(q + 'x ' + n + (st ? ' @ ' + st : '') + (pr ? ' (~P' + parseFloat(pr).toFixed(2) + ')' : ' (Price to be confirmed)'));
                }
            });
            var defStore = (prefStoreInput?.value || '').trim();
            if (summary.length > 0) {
                revItems.textContent = summary.join(' · ');
                revItems.classList.remove('muted');
            } else if (defStore) {
                revItems.textContent = 'Preferred store: ' + defStore + ' (items parsed on submit)';
            } else {
                revItems.textContent = 'Auto-organized from your note (Price to be confirmed)';
            }
        }
    }

    function recalcEstimate() {
        if (!estBox) return;
        var fee = parseFloat(estBox.dataset.deliveryFee || '0') || 0;
        var taxOn = estBox.dataset.taxEnabled === '1';
        var taxRate = parseFloat(estBox.dataset.taxRate || '0') || 0;

        var rows = itemsBody ? itemsBody.querySelectorAll('tr') : [];
        var pricedCount = 0;
        var unpricedCount = 0;
        var itemsSum = 0;
        rows.forEach(function (tr) {
            var name = (tr.querySelector('[name="item_name[]"]')?.value || '').trim();
            if (!name) return;
            var q = parseFloat(tr.querySelector('[name="item_qty[]"]')?.value || '1') || 1;
            var rawP = (tr.querySelector('[name="item_est_price[]"]')?.value || '').trim();
            if (rawP !== '' && !isNaN(parseFloat(rawP)) && parseFloat(rawP) > 0) {
                itemsSum += q * parseFloat(rawP);
                pricedCount++;
            } else {
                unpricedCount++;
            }
        });

        var budgetRaw = (budgetInput?.value || '').trim();
        var hasBudget = budgetRaw !== '' && !isNaN(parseFloat(budgetRaw)) && parseFloat(budgetRaw) > 0;
        var hasUnknown = false;
        var subtotalKnown = null;

        if (pricedCount > 0) {
            subtotalKnown = itemsSum;
            hasUnknown = unpricedCount > 0;
        } else if (hasBudget) {
            subtotalKnown = parseFloat(budgetRaw);
            hasUnknown = unpricedCount > 0;
        } else {
            subtotalKnown = null;
            hasUnknown = true;
        }

        var elSub = document.getElementById('estItemsAmt');
        var elTax = document.getElementById('estTaxAmt');
        var elGrand = document.getElementById('estGrandTotal');

        if (subtotalKnown === null) {
            if (elSub) elSub.textContent = 'Price to be confirmed';
            if (elTax) elTax.textContent = 'To be confirmed';
            if (elGrand) elGrand.textContent = 'P' + fee.toFixed(2) + ' + items TBC';
        } else if (hasUnknown) {
            if (elSub) elSub.textContent = 'P' + subtotalKnown.toFixed(2) + ' + unpriced TBC';
            if (elTax) elTax.textContent = 'To be confirmed';
            if (elGrand) elGrand.textContent = 'P' + (subtotalKnown + fee).toFixed(2) + ' + TBC';
        } else {
            var taxAmt = taxOn ? ((subtotalKnown + fee) * (taxRate / 100)) : 0;
            var grand = subtotalKnown + fee + taxAmt;
            if (elSub) elSub.textContent = 'P' + subtotalKnown.toFixed(2);
            if (elTax) elTax.textContent = 'P' + taxAmt.toFixed(2);
            if (elGrand) elGrand.textContent = 'P' + grand.toFixed(2);
        }
        updateReviewPreview();
    }

    function applySavedBtn(btn) {
        savedBtns.forEach(function (b) { b.classList.remove('is-selected'); });
        btn.classList.add('is-selected');
        savedIdInput.value = btn.dataset.savedId || '';
        if (btn.dataset.savedId && btn.dataset.savedId !== '0') {
            addrInput.value = btn.dataset.formatted || '';
            streetInput.value = btn.dataset.street || '';
            brgyInput.value = btn.dataset.barangay || '';
            cityInput.value = btn.dataset.city || cityInput.value;
            provInput.value = btn.dataset.province || provInput.value;
            landInput.value = btn.dataset.landmarks || '';
            latInput.value = btn.dataset.lat || '';
            lngInput.value = btn.dataset.lng || '';
            precInput.value = (btn.dataset.lat && btn.dataset.lng) ? 'saved_profile' : 'manual_text';
        } else {
            addrInput.value = '';
            latInput.value = '';
            lngInput.value = '';
            precInput.value = 'manual_text';
            addrInput.focus();
        }
        updateReviewPreview();
    }
    savedBtns.forEach(function (btn) {
        btn.addEventListener('click', function () { applySavedBtn(btn); });
        if (btn.classList.contains('is-selected') && btn.dataset.savedId && btn.dataset.savedId !== '0') {
            applySavedBtn(btn);
        }
    });

    // Compact Expandable Popular Stores Menu (Jollibee, McDonald's, Chowking)
    var POPULAR_MENUS = {
        "Jollibee": [
            { name: "1-pc Chickenjoy w/ Rice & Drink", price: 115, cat: "Fast Food" },
            { name: "2-pc Chickenjoy w/ Rice", price: 185, cat: "Fast Food" },
            { name: "1-pc Burger Steak w/ Rice", price: 75, cat: "Fast Food" },
            { name: "Jolly Spaghetti w/ Drink", price: 85, cat: "Fast Food" },
            { name: "Yumburger Solo", price: 45, cat: "Fast Food" },
            { name: "Jolly Crispy Fries (Large)", price: 75, cat: "Fast Food" },
            { name: "Peach Mango Pie", price: 49, cat: "Fast Food" },
            { name: "Large Coke / Coke Float", price: 59, cat: "Fast Food" }
        ],
        "McDonald's": [
            { name: "1-pc Chicken McDo w/ Rice & Drink", price: 128, cat: "Fast Food" },
            { name: "2-pc Chicken McDo w/ Medium Drink", price: 199, cat: "Fast Food" },
            { name: "1-pc Spicy Chicken McDo w/ Rice", price: 149, cat: "Fast Food" },
            { name: "6-pc Chicken McNuggets w/ Rice & Drink", price: 135, cat: "Fast Food" },
            { name: "Big Mac Solo", price: 189, cat: "Fast Food" },
            { name: "McCrispy Chicken Sandwich", price: 69, cat: "Fast Food" },
            { name: "Medium Fries & Regular Drink", price: 99, cat: "Fast Food" },
            { name: "Oreo McFlurry", price: 65, cat: "Fast Food" }
        ],
        "Chowking": [
            { name: "Pork Chao Fan w/ Steamed Siomai", price: 115, cat: "Fast Food" },
            { name: "Beef Chao Fan", price: 119, cat: "Fast Food" },
            { name: "Chinese-Style Fried Chicken Lauriat", price: 215, cat: "Fast Food" },
            { name: "Sweet & Sour Pork Lauriat", price: 219, cat: "Fast Food" },
            { name: "Wanton Mami (Regular)", price: 105, cat: "Fast Food" },
            { name: "4-pc Pork Siomai", price: 65, cat: "Fast Food" },
            { name: "SuperSangkap Halo-Halo (Small)", price: 79, cat: "Fast Food" },
            { name: "Buchi (3 pcs)", price: 65, cat: "Fast Food" }
        ]
    };

    var popTabs = document.querySelectorAll('.pop-store-tab');
    var popDrawer = document.getElementById('popStoreMenuPanel');
    var popTitle = document.getElementById('popMenuStoreTitle');
    var popGrid = document.getElementById('popMenuGrid');
    var popCloseBtn = document.getElementById('popStoreCloseBtn');
    var activePopStore = '';

    function closePopDrawer() {
        activePopStore = '';
        if (popDrawer) popDrawer.style.display = 'none';
        if (popCloseBtn) popCloseBtn.style.display = 'none';
        popTabs.forEach(function (b) { b.classList.remove('is-open'); b.setAttribute('aria-expanded', 'false'); });
    }

    function openPopStore(storeName) {
        if (!popDrawer || !popGrid || !POPULAR_MENUS[storeName]) return;
        if (activePopStore === storeName) {
            closePopDrawer();
            return;
        }
        activePopStore = storeName;
        popTabs.forEach(function (b) {
            var on = b.dataset.popStore === storeName;
            b.classList.toggle('is-open', on);
            b.setAttribute('aria-expanded', on ? 'true' : 'false');
        });
        if (popTitle) popTitle.textContent = storeName + ' Menu';
        popGrid.innerHTML = '';
        POPULAR_MENUS[storeName].forEach(function (item) {
            var card = document.createElement('div');
            card.className = 'pop-food-card';
            card.innerHTML =
                '<div class="pop-food-info">' +
                    '<strong>' + item.name.replace(/</g, '&lt;') + '</strong>' +
                    '<span class="pop-food-price mono">&#8369;' + item.price.toFixed(0) + '</span>' +
                '</div>' +
                '<button type="button" class="btn sm pop-food-add">+ Add</button>';
            card.querySelector('.pop-food-add').addEventListener('click', function () {
                var btn = this;
                if (prefStoreInput && !prefStoreInput.value.trim()) {
                    prefStoreInput.value = storeName;
                }
                var existing = null;
                itemsBody.querySelectorAll('tr').forEach(function (tr) {
                    var nm = (tr.querySelector('[name="item_name[]"]')?.value || '').trim();
                    var st = (tr.querySelector('[name="item_store[]"]')?.value || '').trim();
                    if (nm === item.name && st === storeName) existing = tr;
                });
                if (existing) {
                    var qIn = existing.querySelector('[name="item_qty[]"]');
                    if (qIn) qIn.value = String((parseFloat(qIn.value || '1') || 1) + 1);
                    recalcEstimate();
                } else {
                    addItemRow({
                        item_name: item.name,
                        quantity: 1,
                        suggested_category: item.cat,
                        preferred_store: storeName,
                        estimated_unit_price: item.price
                    });
                }
                if (noteInput) {
                    var lines = [];
                    itemsBody.querySelectorAll('tr').forEach(function (tr) {
                        var nm = (tr.querySelector('[name="item_name[]"]')?.value || '').trim();
                        var q = (tr.querySelector('[name="item_qty[]"]')?.value || '1').trim();
                        var st = (tr.querySelector('[name="item_store[]"]')?.value || '').trim();
                        if (nm) lines.push(q + 'x ' + nm + (st ? ' (' + st + ')' : ''));
                    });
                    if (lines.length > 0) {
                        noteInput.value = lines.join('\n');
                    }
                }
                updateReviewPreview();
                btn.textContent = 'Added ✓';
                btn.classList.add('ok');
                setTimeout(function () { btn.textContent = '+ Add'; btn.classList.remove('ok'); }, 900);
            });
            popGrid.appendChild(card);
        });
        popDrawer.style.display = 'block';
        if (popCloseBtn) popCloseBtn.style.display = 'inline-block';
    }

    popTabs.forEach(function (tab) {
        tab.addEventListener('click', function () { openPopStore(tab.dataset.popStore); });
    });
    popCloseBtn?.addEventListener('click', closePopDrawer);
    prefStoreInput?.addEventListener('input', updateReviewPreview);

    // PH-bounded address autocomplete + optional manual pin refinement
    var suggBox = document.getElementById('custAddrSuggestions');
    var addrStatusEl = document.getElementById('custAddrStatus');
    var orderMapWrap = document.getElementById('custOrderMapWrap');
    var orderMapBtn = document.getElementById('toggleCustOrderMapBtn');
    var pinReadout = document.getElementById('custPinReadout');
    var orderMap = null, orderMarker = null;
    var defLat = parseFloat(formEl.dataset.defaultLat || '10.9500') || 10.9500;
    var defLng = parseFloat(formEl.dataset.defaultLng || '123.3000') || 123.3000;
    var tileUrl = formEl.dataset.tileUrl || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
    var tileAttribution = formEl.dataset.tileAttr || '&copy; OpenStreetMap contributors';

    function ensureOrderMap(lat, lng) {
        if (!orderMapWrap || !window.L) return;
        orderMapWrap.style.display = 'block';
        var la = !isNaN(lat) ? lat : defLat;
        var ln = !isNaN(lng) ? lng : defLng;
        if (!orderMap) {
            orderMap = L.map('custOrderMap').setView([la, ln], 15);
            L.tileLayer(tileUrl, {
                attribution: tileAttribution,
                maxZoom: 19
            }).addTo(orderMap);
            orderMap.on('click', function (ev) {
                setOrderPin(ev.latlng.lat, ev.latlng.lng, 'manual_pin');
            });
        }
        setTimeout(function () { orderMap.invalidateSize(); }, 160);
        if (!isNaN(lat) && !isNaN(lng)) setOrderPin(lat, lng, null);
    }

    function setOrderPin(lat, lng, precOverride) {
        latInput.value = lat.toFixed(6);
        lngInput.value = lng.toFixed(6);
        if (precOverride) precInput.value = precOverride;
        if (pinReadout) pinReadout.textContent = 'Selected pin: ' + lat.toFixed(5) + ', ' + lng.toFixed(5) + ' (drag to refine)';
        if (orderMap && window.L) {
            if (!orderMarker) {
                orderMarker = L.marker([lat, lng], { draggable: true }).addTo(orderMap);
                orderMarker.on('dragend', function () {
                    var p = orderMarker.getLatLng();
                    latInput.value = p.lat.toFixed(6);
                    lngInput.value = p.lng.toFixed(6);
                    precInput.value = 'manual_pin';
                    if (pinReadout) pinReadout.textContent = 'Refined pin: ' + p.lat.toFixed(5) + ', ' + p.lng.toFixed(5);
                });
            } else {
                orderMarker.setLatLng([lat, lng]);
            }
            orderMap.setView([lat, lng], 16);
        }
    }

    orderMapBtn?.addEventListener('click', function () {
        if (orderMapWrap.style.display === 'none') {
            ensureOrderMap(parseFloat(latInput.value), parseFloat(lngInput.value));
        } else {
            orderMapWrap.style.display = 'none';
        }
    });

    var timer = null;
    if (addrInput && suggBox) {
        addrInput.addEventListener('input', function () {
            savedIdInput.value = '';
            updateReviewPreview();
            clearTimeout(timer);
            var q = addrInput.value.trim();
            if (q.length < 2) { suggBox.style.display = 'none'; return; }
            timer = setTimeout(function () {
                fetch('index.php?page=stores&action=geocodeJson&q=' + encodeURIComponent(q))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (addrStatusEl && data && data.notice) addrStatusEl.textContent = data.notice;
                        if (!data || !data.ok || !Array.isArray(data.results) || !data.results.length) {
                            suggBox.style.display = 'none';
                            return;
                        }
                        suggBox.innerHTML = '';
                        data.results.forEach(function (item) {
                            var b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'addr-suggestion-item';
                            var label = item.formatted_address || item.display_name || '';
                            b.innerHTML = '<strong>' + label.replace(/</g, '&lt;') + '</strong>' +
                                (item.precision_label ? '<div class="muted small">' + item.precision_label.replace(/</g, '&lt;') + '</div>' : '');
                            b.addEventListener('click', function () {
                                addrInput.value = label;
                                streetInput.value = item.street_address || '';
                                brgyInput.value = item.barangay || '';
                                cityInput.value = item.city_municipality || cityInput.value;
                                provInput.value = item.province || provInput.value;
                                var la = parseFloat(item.lat ?? item.latitude);
                                var ln = parseFloat(item.lng ?? item.longitude);
                                latInput.value = !isNaN(la) ? la.toFixed(6) : '';
                                lngInput.value = !isNaN(ln) ? ln.toFixed(6) : '';
                                precInput.value = item.location_precision || 'street_level';
                                document.getElementById('custProvider').value = item.geocode_provider || 'nominatim_ph_bounded';
                                suggBox.style.display = 'none';
                                if (!isNaN(la) && !isNaN(ln)) {
                                    ensureOrderMap(la, ln);
                                }
                                updateReviewPreview();
                            });
                            suggBox.appendChild(b);
                        });
                        suggBox.style.display = 'block';
                    }).catch(function () { suggBox.style.display = 'none'; });
            }, 340);
        });
    }
    document.addEventListener('click', function (e) {
        if (suggBox && !suggBox.contains(e.target) && e.target !== addrInput) suggBox.style.display = 'none';
    });

    // Rider radio cards
    var riderCards = document.querySelectorAll('.rider-choice-card');
    var prefRiderInput = document.getElementById('custPreferredRiderId');
    var revRider = document.getElementById('revRider');
    riderCards.forEach(function (card) {
        var radio = card.querySelector('input[type="radio"]');
        if (!radio) return;
        radio.addEventListener('change', function () {
            riderCards.forEach(function (c) { c.classList.remove('is-selected'); });
            card.classList.add('is-selected');
            prefRiderInput.value = radio.dataset.riderId && radio.dataset.riderId !== '0' ? radio.dataset.riderId : '';
            if (revRider) revRider.textContent = radio.dataset.riderLabel || 'Any Available Rider';
        });
    });

    // Optional receipt name override toggle in Step 4
    document.getElementById('toggleOrderReceiptName')?.addEventListener('click', function () {
        var w = document.getElementById('orderReceiptNameWrap');
        if (w) w.style.display = (w.style.display === 'none') ? 'block' : 'none';
    });
    recNameInput?.addEventListener('input', updateReviewPreview);

    // Payment method toggle
    var paySel = document.getElementById('custPaymentMethod');
    var advFields = document.getElementById('custAdvancePayFields');
    if (paySel && advFields) {
        paySel.addEventListener('change', function () {
            advFields.style.display = paySel.value === 'advance_payment' ? 'flex' : 'none';
        });
    }

    function addItemRow(it) {
        itemsWrap.style.display = 'block';
        var defaultStore = (it.preferred_store || prefStoreInput?.value || '').trim();
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td><input type="text" name="item_name[]" value="' + (it.item_name || '').replace(/"/g, '&quot;') + '" placeholder="Product name" required>' +
            '<input type="hidden" name="item_category[]" value="' + (it.suggested_category || 'Other').replace(/"/g, '&quot;') + '">' +
            '<input type="hidden" name="item_unit[]" value="' + (it.unit || '').replace(/"/g, '&quot;') + '"></td>' +
            '<td><input type="number" step="0.5" min="0.5" name="item_qty[]" value="' + (it.quantity || '1') + '" required></td>' +
            '<td><input type="text" name="item_specs[]" value="' + (it.specifications || '').replace(/"/g, '&quot;') + '" placeholder="Size / variant" style="margin-bottom:4px;">' +
            '<input type="text" name="item_brand[]" value="' + (it.preferred_brand || '').replace(/"/g, '&quot;') + '" placeholder="Preferred brand (opt.)"></td>' +
            '<td><input type="text" name="item_store[]" value="' + defaultStore.replace(/"/g, '&quot;') + '" placeholder="Any nearby store"></td>' +
            '<td><input type="number" step="0.01" min="0.01" name="item_est_price[]" value="' + (it.estimated_unit_price ? Number(it.estimated_unit_price).toFixed(2) : '') + '" placeholder="Price TBC"></td>' +
            '<td><button type="button" class="btn alt sm remove-item-btn">&times;</button></td>';
        tr.querySelector('.remove-item-btn').addEventListener('click', function () {
            tr.remove();
            recalcEstimate();
        });
        tr.querySelectorAll('input').forEach(function (inp) { inp.addEventListener('input', recalcEstimate); });
        itemsBody.appendChild(tr);
        recalcEstimate();
    }

    document.getElementById('custAddItemRowBtn')?.addEventListener('click', function () { addItemRow({}); });
    document.getElementById('custOrganizeBtn')?.addEventListener('click', function () {
        var note = noteInput?.value.trim() || '';
        if (!note) return;
        fetch('index.php?page=workspace&action=parseNote', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ note: note })
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ok && data.parsed && Array.isArray(data.parsed.items)) {
                itemsBody.innerHTML = '';
                if (data.parsed.items.length === 0) {
                    addItemRow({ item_name: note });
                } else {
                    data.parsed.items.forEach(addItemRow);
                }
            }
        });
    });

    noteInput?.addEventListener('input', updateReviewPreview);
    budgetInput?.addEventListener('input', recalcEstimate);
    recalcEstimate();
})();
