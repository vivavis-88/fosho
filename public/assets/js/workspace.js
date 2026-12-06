(function () {
  function getCsrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function debounce(fn, waitMs) {
    var timer = null;
    return function () {
      var args = arguments;
      var ctx = this;
      clearTimeout(timer);
      timer = setTimeout(function () { fn.apply(ctx, args); }, waitMs);
    };
  }

  function postForm(actionUrl, fields) {
    var form = document.createElement('form');
    form.method = 'POST';
    form.action = actionUrl;
    form.style.display = 'none';
    Object.keys(fields).forEach(function (k) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = k;
      input.value = fields[k] !== null && fields[k] !== undefined ? String(fields[k]) : '';
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }

  function isInPhilippines(lat, lng) {
    return !isNaN(lat) && !isNaN(lng) && lat >= 4.4 && lat <= 21.5 && lng >= 116.0 && lng <= 127.2;
  }

  document.addEventListener('DOMContentLoaded', function () {
    // =========================================================
    // 1. SMART RIDER ORDER NOTEBOOK (Composer & Expandable Orders)
    // =========================================================
    var toggleNewBtn = document.getElementById('toggleNewOrderBtn');
    var closeNewBtn = document.getElementById('closeNewOrderBtn');
    var newOrderPanel = document.getElementById('newOrderPanel');

    if (toggleNewBtn && newOrderPanel) {
      toggleNewBtn.addEventListener('click', function () {
        var collapsed = newOrderPanel.classList.toggle('is-collapsed');
        toggleNewBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        if (!collapsed) {
          var noteEl = document.getElementById('original_note');
          if (noteEl) noteEl.focus();
        }
      });
    }
    if (closeNewBtn && newOrderPanel) {
      closeNewBtn.addEventListener('click', function () {
        newOrderPanel.classList.add('is-collapsed');
        if (toggleNewBtn) toggleNewBtn.setAttribute('aria-expanded', 'false');
      });
    }

    // Existing customer dropdown auto-fills name/contact & loads saved profile addresses
    var existingCustSel = document.getElementById('new_customer_select');
    var custNameInput = document.getElementById('customer_name');
    var custContactInput = document.getElementById('customer_contact');
    var savedAddrGroup = document.getElementById('savedAddressesGroup');
    var savedAddrSelect = document.getElementById('saved_address_select');
    var savedAddrIdInput = document.getElementById('newOrderSavedAddrId');
    var cachedSavedAddresses = [];

    if (existingCustSel && custNameInput) {
      existingCustSel.addEventListener('change', async function () {
        var opt = existingCustSel.options[existingCustSel.selectedIndex];
        if (!opt || !opt.value) {
          if (savedAddrGroup) savedAddrGroup.style.display = 'none';
          if (savedAddrIdInput) savedAddrIdInput.value = '';
          cachedSavedAddresses = [];
          return;
        }
        custNameInput.value = opt.getAttribute('data-name') || '';
        if (custContactInput) {
          custContactInput.value = opt.getAttribute('data-contact') || '';
        }

        if (savedAddrGroup && savedAddrSelect) {
          try {
            var res = await fetch('index.php?page=workspace&action=customerAddressesJson&customer_id=' + encodeURIComponent(opt.value));
            var data = await res.json();
            cachedSavedAddresses = (data && data.ok && Array.isArray(data.addresses)) ? data.addresses : [];
            savedAddrSelect.innerHTML = '<option value="">— Enter a different delivery destination —</option>';
            if (cachedSavedAddresses.length > 0) {
              cachedSavedAddresses.forEach(function (a) {
                var o = document.createElement('option');
                o.value = String(a.address_id);
                o.textContent = (a.label || 'Saved') + ': ' + String(a.formatted_address || '').slice(0, 72);
                savedAddrSelect.appendChild(o);
              });
              savedAddrGroup.style.display = 'flex';
            } else {
              savedAddrGroup.style.display = 'none';
            }
          } catch (e) {
            savedAddrGroup.style.display = 'none';
          }
        }
      });
    }

    // Expandable Order Cards
    document.querySelectorAll('[data-order-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var card = btn.closest('.ws-order-item');
        if (!card) return;
        var body = card.querySelector('.ws-order-body');
        if (!body) return;
        var willOpen = body.hasAttribute('hidden');
        if (willOpen) {
          body.removeAttribute('hidden');
          card.classList.add('is-open');
          btn.setAttribute('aria-expanded', 'true');
        } else {
          body.setAttribute('hidden', '');
          card.classList.remove('is-open');
          btn.setAttribute('aria-expanded', 'false');
        }
      });
    });

    // Quick-Note Preset Chips inside expanded orders
    document.querySelectorAll('.js-quick-note-chip').forEach(function (chip) {
      chip.addEventListener('click', function () {
        var section = chip.closest('.ws-section');
        if (!section) return;
        var form = section.querySelector('.js-note-form');
        if (!form) return;
        var typeSel = form.querySelector('select[name="note_type"]');
        var bodyIn = form.querySelector('input[name="body"]');
        if (typeSel) typeSel.value = chip.getAttribute('data-note-type') || 'general';
        if (bodyIn) {
          bodyIn.value = chip.getAttribute('data-note-text') || '';
          bodyIn.focus();
          bodyIn.setSelectionRange(bodyIn.value.length, bodyIn.value.length);
        }
      });
    });

    // Natural-Language Order Note Organizer
    var parseBtn = document.getElementById('parseNoteBtn');
    var addManualRowBtn = document.getElementById('addManualItemRowBtn');
    var parsedWrap = document.getElementById('parsedItemsWrap');
    var parsedList = document.getElementById('parsedItemsList');
    var parseStatus = document.getElementById('parseNoteStatus');
    var noteTextarea = document.getElementById('original_note');
    var instrInput = document.getElementById('additional_instructions');

    var CATEGORIES = [
      'Bakery', 'Restaurant', 'Fast Food', 'Grocery Store', 'Convenience Store',
      'Public Market', 'Local Stall', 'General Merchandise', 'Pharmacy', 'Other'
    ];

    function appendDraftItemRow(item) {
      if (!parsedList || !parsedWrap) return;
      parsedWrap.style.display = 'block';
      var row = document.createElement('div');
      row.className = 'ws-draft-item-row';
      var catOptions = CATEGORIES.map(function (c) {
        var sel = (item && item.suggested_category === c) ? ' selected' : '';
        return '<option value="' + escapeHtml(c) + '"' + sel + '>' + escapeHtml(c) + '</option>';
      }).join('');
      var qtyVal = (item && item.quantity !== null && item.quantity !== undefined && item.quantity !== '') ? String(item.quantity) : '';
      var storeVal = (item && item.preferred_store) ? item.preferred_store : '';
      var brandVal = (item && item.preferred_brand) ? item.preferred_brand : '';
      row.innerHTML =
        '<input type="text" name="item_name[]" placeholder="Product name *" value="' + escapeHtml(item ? item.item_name : '') + '" required>' +
        '<input type="number" step="0.01" min="0.01" name="item_qty[]" placeholder="Qty" value="' + escapeHtml(qtyVal) + '" class="ws-qty-in">' +
        '<input type="text" name="item_unit[]" placeholder="Unit" value="' + escapeHtml(item ? item.unit : '') + '" class="ws-unit-in">' +
        '<select name="item_category[]" class="f ws-cat-in">' + catOptions + '</select>' +
        '<input type="text" name="item_store[]" placeholder="Preferred store / brand" value="' + escapeHtml(storeVal || brandVal) + '">' +
        '<input type="hidden" name="item_brand[]" value="' + escapeHtml(brandVal) + '">' +
        '<input type="text" name="item_specs[]" placeholder="Details / notes" value="' + escapeHtml(item ? item.specifications : '') + '">' +
        '<button type="button" class="btn alt sm ws-remove-draft" title="Remove">&times;</button>';
      row.querySelector('.ws-remove-draft').addEventListener('click', function () {
        row.remove();
        if (parsedList.children.length === 0) {
          parsedWrap.style.display = 'none';
        }
      });
      parsedList.appendChild(row);
    }

    if (addManualRowBtn) {
      addManualRowBtn.addEventListener('click', function () {
        appendDraftItemRow({ item_name: '', quantity: '', unit: '', suggested_category: 'Other', specifications: '', preferred_store: '', preferred_brand: '' });
      });
    }

    if (parseBtn && noteTextarea) {
      parseBtn.addEventListener('click', async function () {
        var text = noteTextarea.value.trim();
        if (!text) {
          if (parseStatus) parseStatus.textContent = 'Write a customer note first.';
          return;
        }
        parseBtn.disabled = true;
        if (parseStatus) parseStatus.textContent = 'Organizing note...';
        try {
          var res = await fetch('index.php?page=workspace&action=parseNote', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ note: text })
          });
          var data = await res.json();
          if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Could not organize note.');
          }
          var parsed = data.parsed || { items: [], instructions: [] };
          if (parsedList) parsedList.innerHTML = '';
          if (parsed.items && parsed.items.length > 0) {
            parsed.items.forEach(appendDraftItemRow);
            var storeHintMsg = (parsed.suggested_stores && parsed.suggested_stores.length > 0)
              ? ' Suggested store: ' + parsed.suggested_stores.join(', ') + '.'
              : '';
            if (parseStatus) {
              parseStatus.textContent = 'Suggested ' + parsed.items.length + ' product(s).' + storeHintMsg + ' Review or edit before saving.';
            }
          } else {
            appendDraftItemRow({ item_name: '', quantity: '', unit: '', suggested_category: 'Other', specifications: '' });
            if (parseStatus) {
              parseStatus.textContent = 'No distinct items auto-detected. Add items manually below.';
            }
          }
          if (instrInput && !instrInput.value.trim() && parsed.instructions && parsed.instructions.length > 0) {
            instrInput.value = parsed.instructions.join('. ');
          }
        } catch (err) {
          if (parseStatus) {
            parseStatus.textContent = 'Auto-organizer unavailable. Use "+ Add Item Manually" below.';
          }
          appendDraftItemRow({ item_name: '', quantity: '', unit: '', suggested_category: 'Other', specifications: '' });
        } finally {
          parseBtn.disabled = false;
        }
      });
    }

    // =========================================================
    // 2. SINGLE CONSOLIDATED CUSTOMER ADDRESS SEARCH (PH + Service Area)
    //    Strictly separate from Rider GPS / Store Discovery context!
    // =========================================================
    var deliveryAddrInput = document.getElementById('delivery_address');
    var addrSearchBtn = document.getElementById('btnSearchCustAddress');
    var addrSuggestionsEl = document.getElementById('custAddrSuggestions');
    var addrSearchStatus = document.getElementById('custAddrSearchStatus');
    var landmarksInput = document.getElementById('landmarks_directions');
    var destLatInput = document.getElementById('newOrderLat');
    var destLngInput = document.getElementById('newOrderLng');
    var destStreetInput = document.getElementById('newOrderStreet');
    var destBrgyInput = document.getElementById('newOrderBarangay');
    var destCityInput = document.getElementById('newOrderCity');
    var destProvInput = document.getElementById('newOrderProvince');
    var destPrecisionInput = document.getElementById('newOrderPrecision');
    var destProviderInput = document.getElementById('newOrderProvider');
    var destPrecisionTag = document.getElementById('destPrecisionTag');
    var destPrecisionText = document.getElementById('destPrecisionText');
    var destPinLabel = document.getElementById('destPinLabel');
    var toggleDestMapBtn = document.getElementById('toggleDestMapBtn');
    var destMapWrap = document.getElementById('destMapWrap');

    var PRECISION_TEXT = {
      exact_address: 'Exact address match',
      street_level: 'Street-level match (confirm house/entrance)',
      barangay_locality: 'Barangay / locality area (add landmarks if needed)',
      general_area: 'General area only (add street & landmarks)',
      manual_pin: 'Refined customer destination pin',
      manual_text: 'Manually entered address'
    };

    var destMapInstance = null;
    var destMarker = null;

    function updatePrecisionUI(code) {
      var safeCode = PRECISION_TEXT[code] ? code : 'manual_text';
      if (destPrecisionInput) destPrecisionInput.value = safeCode;
      if (destPrecisionText) destPrecisionText.textContent = PRECISION_TEXT[safeCode];
      if (destPrecisionTag) {
        var tone = (safeCode === 'exact_address' || safeCode === 'manual_pin') ? 'ok'
          : (safeCode === 'street_level' ? 'accent'
            : (safeCode === 'barangay_locality' || safeCode === 'general_area' ? 'warn' : 'muted'));
        destPrecisionTag.className = 'st-tag st-' + tone;
      }
    }

    function ensureDestMap(lat, lng, zoom) {
      if (!destMapWrap || !newOrderPanel) return;
      destMapWrap.style.display = 'block';
      if (!window.L) {
        if (destPinLabel) destPinLabel.textContent = 'Map unavailable offline — manual address entry remains active.';
        return;
      }
      var dLat = !isNaN(lat) ? lat : (parseFloat(newOrderPanel.getAttribute('data-default-lat')) || 10.9500);
      var dLng = !isNaN(lng) ? lng : (parseFloat(newOrderPanel.getAttribute('data-default-lng')) || 123.3000);
      if (!destMapInstance) {
        var tUrl = newOrderPanel.getAttribute('data-tile-url') || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
        var tAttr = newOrderPanel.getAttribute('data-tile-attr') || '&copy; OpenStreetMap contributors';
        destMapInstance = L.map('destMap').setView([dLat, dLng], zoom || 14);
        L.tileLayer(tUrl, { attribution: tAttr, maxZoom: 19 }).addTo(destMapInstance);
        destMapInstance.on('click', function (ev) {
          setDestPin(ev.latlng.lat, ev.latlng.lng, 'manual_pin');
        });
      }
      setTimeout(function () {
        if (destMapInstance) destMapInstance.invalidateSize();
      }, 180);
    }

    function setDestPin(lat, lng, precisionOverride) {
      if (destLatInput) destLatInput.value = lat.toFixed(6);
      if (destLngInput) destLngInput.value = lng.toFixed(6);
      if (destPinLabel) destPinLabel.textContent = 'Customer pin: ' + lat.toFixed(5) + ', ' + lng.toFixed(5);
      if (precisionOverride) updatePrecisionUI(precisionOverride);
      if (destMapInstance && window.L) {
        if (!destMarker) {
          destMarker = L.marker([lat, lng], { draggable: true }).addTo(destMapInstance);
          destMarker.on('dragend', function () {
            var ll = destMarker.getLatLng();
            if (destLatInput) destLatInput.value = ll.lat.toFixed(6);
            if (destLngInput) destLngInput.value = ll.lng.toFixed(6);
            if (destPinLabel) destPinLabel.textContent = 'Refined customer pin: ' + ll.lat.toFixed(5) + ', ' + ll.lng.toFixed(5);
            updatePrecisionUI('manual_pin');
          });
        } else {
          destMarker.setLatLng([lat, lng]);
        }
        destMapInstance.setView([lat, lng], 16);
      }
    }

    if (savedAddrSelect) {
      savedAddrSelect.addEventListener('change', function () {
        var val = savedAddrSelect.value;
        if (!val) {
          if (savedAddrIdInput) savedAddrIdInput.value = '';
          return;
        }
        var found = cachedSavedAddresses.find(function (a) { return String(a.address_id) === val; });
        if (!found) return;
        if (savedAddrIdInput) savedAddrIdInput.value = String(found.address_id);
        if (deliveryAddrInput) deliveryAddrInput.value = found.formatted_address || '';
        if (landmarksInput) landmarksInput.value = found.landmarks_directions || '';
        if (destStreetInput) destStreetInput.value = found.street_address || '';
        if (destBrgyInput) destBrgyInput.value = found.barangay || '';
        if (destCityInput) destCityInput.value = found.city_municipality || '';
        if (destProvInput) destProvInput.value = found.province || '';
        if (destProviderInput) destProviderInput.value = 'saved_profile';
        updatePrecisionUI(found.location_precision || 'manual_text');
        if (found.latitude && found.longitude) {
          ensureDestMap(parseFloat(found.latitude), parseFloat(found.longitude), 16);
          setDestPin(parseFloat(found.latitude), parseFloat(found.longitude), found.location_precision || 'manual_pin');
        }
      });
    }

    async function runCustomerAddressSearch() {
      if (!deliveryAddrInput || !addrSuggestionsEl) return;
      var q = deliveryAddrInput.value.trim();
      if (q.length < 2) {
        addrSuggestionsEl.style.display = 'none';
        if (addrSearchStatus) addrSearchStatus.textContent = 'Type a street, barangay, subdivision, or landmark to search.';
        return;
      }
      if (addrSearchStatus) addrSearchStatus.textContent = 'Searching addresses within service area...';
      try {
        var url = 'index.php?page=stores&action=geocodeJson&q=' + encodeURIComponent(q);
        var res = await fetch(url);
        var data = await res.json();
        addrSuggestionsEl.innerHTML = '';
        if (!data.ok || !data.results || data.results.length === 0) {
          addrSuggestionsEl.style.display = 'none';
          if (addrSearchStatus) addrSearchStatus.textContent = data.notice || 'No matching address found in this service area. You can keep your typed address or place a map pin.';
          return;
        }
        if (addrSearchStatus) addrSearchStatus.textContent = data.notice || 'Select a suggestion below:';
        data.results.forEach(function (r) {
          var item = document.createElement('button');
          item.type = 'button';
          item.className = 'ws-autocomplete-item';
          item.innerHTML =
            '<strong>' + escapeHtml(r.display_name) + '</strong>' +
            '<span class="muted" style="font-size:11.5px;">' + escapeHtml(r.precision_label || 'Approximate location') + '</span>';
          item.addEventListener('click', function () {
            deliveryAddrInput.value = r.display_name || '';
            if (savedAddrIdInput) savedAddrIdInput.value = '';
            if (destStreetInput) destStreetInput.value = r.street_address || '';
            if (destBrgyInput) destBrgyInput.value = r.barangay || '';
            if (destCityInput) destCityInput.value = r.city_municipality || '';
            if (destProvInput) destProvInput.value = r.province || '';
            if (destProviderInput) destProviderInput.value = r.geocode_provider || 'nominatim_ph_bounded';
            updatePrecisionUI(r.location_precision || 'general_area');
            addrSuggestionsEl.style.display = 'none';
            if (addrSearchStatus) addrSearchStatus.textContent = 'Selected (' + (r.precision_label || '') + '). Drag pin or add landmarks if needed.';
            ensureDestMap(parseFloat(r.lat), parseFloat(r.lng), 16);
            setDestPin(parseFloat(r.lat), parseFloat(r.lng), r.location_precision || 'street_level');
          });
          addrSuggestionsEl.appendChild(item);
        });
        addrSuggestionsEl.style.display = 'block';
      } catch (err) {
        addrSuggestionsEl.style.display = 'none';
        if (addrSearchStatus) addrSearchStatus.textContent = 'Address search unavailable offline. Your typed address will be saved manually.';
      }
    }

    if (addrSearchBtn) {
      addrSearchBtn.addEventListener('click', runCustomerAddressSearch);
    }
    if (deliveryAddrInput) {
      deliveryAddrInput.addEventListener('input', function () {
        if (savedAddrIdInput) savedAddrIdInput.value = '';
        if (destProviderInput && destProviderInput.value === 'saved_profile') {
          destProviderInput.value = 'manual';
        }
      });
      deliveryAddrInput.addEventListener('input', debounce(function () {
        if (deliveryAddrInput.value.trim().length >= 3) {
          runCustomerAddressSearch();
        } else if (addrSuggestionsEl) {
          addrSuggestionsEl.style.display = 'none';
        }
      }, 450));
      document.addEventListener('click', function (ev) {
        if (addrSuggestionsEl && !addrSuggestionsEl.contains(ev.target) && ev.target !== deliveryAddrInput && ev.target !== addrSearchBtn) {
          addrSuggestionsEl.style.display = 'none';
        }
      });
    }

    if (toggleDestMapBtn && destMapWrap) {
      toggleDestMapBtn.addEventListener('click', function () {
        var showing = destMapWrap.style.display === 'none';
        if (showing) {
          var lat = parseFloat(destLatInput ? destLatInput.value : '') || parseFloat(newOrderPanel.getAttribute('data-default-lat')) || 10.9500;
          var lng = parseFloat(destLngInput ? destLngInput.value : '') || parseFloat(newOrderPanel.getAttribute('data-default-lng')) || 123.3000;
          ensureDestMap(lat, lng, 14);
        } else {
          destMapWrap.style.display = 'none';
        }
      });
    }

    // =========================================================
    // 3. INLINE STORE SEARCH INSIDE EXPANDED ORDERS (PH + Service Area)
    // =========================================================
    document.querySelectorAll('[data-order-store-search]').forEach(function (box) {
      var orderId = box.getAttribute('data-order-store-search');
      var input = box.querySelector('.js-order-store-query');
      var btn = box.querySelector('.js-order-store-btn');
      var resultsEl = box.querySelector('.js-order-store-results');

      async function doOrderStoreSearch() {
        var q = input ? input.value.trim() : '';
        if (q.length < 2) {
          if (resultsEl) resultsEl.style.display = 'none';
          return;
        }
        if (resultsEl) {
          resultsEl.style.display = 'block';
          resultsEl.innerHTML = '<div class="ws-autocomplete-item"><span class="muted">Searching local stores and mapped branches...</span></div>';
        }
        try {
          var res = await fetch('index.php?page=stores&action=suggestJson&live=1&q=' + encodeURIComponent(q));
          var data = await res.json();
          if (!resultsEl) return;
          resultsEl.innerHTML = '';

          var local = data.local || [];
          var external = data.external || [];
          if (local.length === 0 && external.length === 0) {
            resultsEl.innerHTML =
              '<div class="ws-autocomplete-item">' +
                '<span class="muted">' + escapeHtml(data.notice || 'No matching stores found in your selected area. Use "+ Add Manual Store / Stall" below.') + '</span>' +
              '</div>';
            return;
          }

          local.forEach(function (st) {
            var row = document.createElement('button');
            row.type = 'button';
            row.className = 'ws-autocomplete-item';
            var dist = (st.distance_km !== null && st.distance_km !== undefined) ? ' &middot; ' + escapeHtml(st.distance_km) + ' km' : '';
            row.innerHTML =
              '<strong>' + escapeHtml(st.name) + ' <span class="muted" style="font-weight:400;">&middot; ' + escapeHtml(st.category) + dist + '</span></strong>' +
              '<span class="muted" style="font-size:11.5px;">' + escapeHtml(st.address) + ' &mdash; Click to attach store stop</span>';
            row.addEventListener('click', function () {
              postForm('index.php?page=workspace&action=attachStop', {
                _csrf: getCsrfToken(),
                order_id: orderId,
                establishment_id: st.establishment_id
              });
            });
            resultsEl.appendChild(row);
          });

          external.forEach(function (p) {
            var row = document.createElement('button');
            row.type = 'button';
            row.className = 'ws-autocomplete-item';
            row.innerHTML =
              '<strong>' + escapeHtml(p.name) + ' <span class="muted" style="font-weight:400;">&middot; ' + escapeHtml(p.category) + ' &middot; ' + escapeHtml(p.distance_km) + ' km</span></strong>' +
              '<span class="muted" style="font-size:11.5px;">' + escapeHtml(p.address) + ' &mdash; Click to save &amp; attach stop</span>';
            row.addEventListener('click', function () {
              postForm('index.php?page=stores&action=selectExternalForOrder', {
                _csrf: getCsrfToken(),
                order_id: orderId,
                go_workspace: '1',
                name: p.name,
                category: p.category,
                address: p.address,
                locality: p.locality || '',
                latitude: p.latitude || '',
                longitude: p.longitude || '',
                contact_no: p.contact_no || '',
                external_place_id: p.external_place_id || ''
              });
            });
            resultsEl.appendChild(row);
          });
        } catch (err) {
          if (resultsEl) {
            resultsEl.innerHTML = '<div class="ws-autocomplete-item"><span class="muted">Store search unavailable right now. Use "+ Add Manual Store / Stall" below.</span></div>';
          }
        }
      }

      if (btn) btn.addEventListener('click', doOrderStoreSearch);
      if (input) {
        input.addEventListener('keydown', function (e) {
          if (e.key === 'Enter') {
            e.preventDefault();
            doOrderStoreSearch();
          }
        });
      }
    });

    // =========================================================
    // 4. RIDER-ONLY STORE SEARCH & MODERN ROUTE GUIDE MAP
    // =========================================================
    var storeRoot = document.getElementById('storeDiscoveryRoot');
    var toggleAddStoreBtn = document.getElementById('toggleAddStoreBtn');
    var closeAddStoreBtn = document.getElementById('closeAddStoreBtn');
    var addStorePanel = document.getElementById('addStorePanel');
    var toggleCityBtn = document.getElementById('toggleCityDrawerBtn');
    var cityDrawer = document.getElementById('citySwitcherDrawer');

    if (toggleAddStoreBtn && addStorePanel) {
      toggleAddStoreBtn.addEventListener('click', function () {
        addStorePanel.classList.toggle('is-collapsed');
        if (!addStorePanel.classList.contains('is-collapsed')) {
          var sn = document.getElementById('store_name');
          if (sn) sn.focus();
        }
      });
    }
    if (closeAddStoreBtn && addStorePanel) {
      closeAddStoreBtn.addEventListener('click', function () {
        addStorePanel.classList.add('is-collapsed');
      });
    }
    if (toggleCityBtn && cityDrawer) {
      toggleCityBtn.addEventListener('click', function () {
        cityDrawer.classList.toggle('is-collapsed');
      });
    }

    if (storeRoot) {
      var mapEl = document.getElementById('storeMap');
      var noticeEl = document.getElementById('storeDiscoveryNotice');
      var coordsReadout = document.getElementById('mapCoordsReadout');
      var searchLatEl = document.getElementById('searchLat');
      var searchLngEl = document.getElementById('searchLng');
      var storeSearchQ = document.getElementById('storeSearchQ');
      var storeAcList = document.getElementById('storeAutocompleteList');
      var activeOrderSel = document.getElementById('storeActiveOrderSel');
      var manualOrderInput = document.getElementById('manualStoreOrderId');
      var manualLatEl = document.getElementById('store_lat');
      var manualLngEl = document.getElementById('store_lng');

      var trackerRouteCard = document.getElementById('trackerRouteCard');
      var trackerStoreName = document.getElementById('trackerStoreName');
      var trackerStoreAddr = document.getElementById('trackerStoreAddr');
      var trackerDistVal = document.getElementById('trackerDistVal');
      var trackerEtaVal = document.getElementById('trackerEtaVal');
      var trackerRouteKicker = document.getElementById('trackerRouteKicker');
      var trackerModeLabel = document.getElementById('trackerModeLabel');
      var trackerLiveDot = document.getElementById('trackerLiveDot');
      var btnRecenterRoute = document.getElementById('btnRecenterRoute');

      var currentLat = parseFloat(storeRoot.getAttribute('data-default-lat')) || 10.9500;
      var currentLng = parseFloat(storeRoot.getAttribute('data-default-lng')) || 123.3000;
      var hasLiveGps = false;
      var gpsWatchId = null;
      var activeTarget = null;

      function currentOrderId() {
        if (activeOrderSel && activeOrderSel.value) return activeOrderSel.value;
        return storeRoot.getAttribute('data-order-id') || '0';
      }

      if (activeOrderSel) {
        activeOrderSel.addEventListener('change', function () {
          storeRoot.setAttribute('data-order-id', activeOrderSel.value);
          if (manualOrderInput) manualOrderInput.value = activeOrderSel.value;
        });
      }

      var storeMap = null;
      var riderMarker = null;
      var targetMarker = null;
      var routeLayer = null;
      var markersLayer = null;

      function setNotice(msg) {
        if (noticeEl) noticeEl.textContent = msg || '';
      }

      function haversineKm(lat1, lng1, lat2, lng2) {
        var R = 6371;
        var dLat = (lat2 - lat1) * Math.PI / 180;
        var dLng = (lng2 - lng1) * Math.PI / 180;
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
      }

      function formatDistance(km) {
        if (km < 1) return Math.max(10, Math.round(km * 1000)) + ' m';
        return km.toFixed(km < 10 ? 2 : 1) + ' km';
      }

      function formatEta(km, durationSec) {
        var mins = durationSec ? Math.max(1, Math.round(durationSec / 60)) : Math.max(1, Math.round((km / 24) * 60));
        return mins < 60 ? ('~' + mins + ' min') : ('~' + Math.floor(mins / 60) + 'h ' + (mins % 60) + 'm');
      }

      function makeRiderIcon() {
        return L.divIcon({
          className: 'tracker-rider-pin-wrap',
          html: '<div class="tracker-rider-pin" title="Your Location"><svg viewBox="0 0 24 24" width="16" height="16" fill="#ffffff"><path d="M12 2L4.5 20.29l.71.71L12 18l6.79 3 .71-.71z"/></svg></div>',
          iconSize: [36, 36],
          iconAnchor: [18, 18]
        });
      }

      function makeStoreTargetIcon() {
        return L.divIcon({
          className: 'tracker-target-pin-wrap',
          html: '<div class="tracker-target-pin"><span class="tracker-target-halo"></span><span class="tracker-target-core"></span></div>',
          iconSize: [34, 34],
          iconAnchor: [17, 17]
        });
      }

      function makeSubtleStoreDot() {
        return L.divIcon({
          className: 'tracker-subtle-pin-wrap',
          html: '<div class="tracker-subtle-pin"></div>',
          iconSize: [14, 14],
          iconAnchor: [7, 7]
        });
      }

      function ensureRiderPin() {
        if (!storeMap || !window.L) return;
        if (!riderMarker) {
          riderMarker = L.marker([currentLat, currentLng], { icon: makeRiderIcon(), zIndexOffset: 500 })
            .addTo(storeMap)
            .bindPopup(hasLiveGps ? '<strong>Your Live GPS Location</strong>' : '<strong>Rider Starting Point</strong>');
        } else {
          riderMarker.setLatLng([currentLat, currentLng]);
        }
      }

      function updateSearchPin(lat, lng, fromGps) {
        currentLat = lat;
        currentLng = lng;
        if (fromGps) {
          hasLiveGps = true;
          if (trackerModeLabel) trackerModeLabel.textContent = 'Live GPS Tracking';
          if (trackerLiveDot) trackerLiveDot.classList.add('is-live');
        }
        if (searchLatEl) searchLatEl.value = lat.toFixed(6);
        if (searchLngEl) searchLngEl.value = lng.toFixed(6);
        if (manualLatEl && !manualLatEl.value) manualLatEl.value = lat.toFixed(6);
        if (manualLngEl && !manualLngEl.value) manualLngEl.value = lng.toFixed(6);
        if (coordsReadout) coordsReadout.textContent = lat.toFixed(4) + ', ' + lng.toFixed(4);
        ensureRiderPin();
        if (activeTarget) {
          pinpointAndGuide(activeTarget, false);
        } else if (storeMap) {
          storeMap.setView([lat, lng], Math.max(storeMap.getZoom(), 14));
        }
      }

      function buildFallbackPath(lat1, lng1, lat2, lng2) {
        // Neat urban-grid style stepped path when road routing service is offline
        var midLat1 = lat1 + (lat2 - lat1) * 0.35;
        var midLng1 = lng1 + (lng2 - lng1) * 0.55;
        var midLat2 = lat1 + (lat2 - lat1) * 0.72;
        return [
          [lat1, lng1],
          [midLat1, lng1],
          [midLat1, midLng1],
          [midLat2, midLng1],
          [midLat2, lng2],
          [lat2, lng2]
        ];
      }

      function drawRoutePolyline(coords, fitView) {
        if (!storeMap || !routeLayer || !window.L) return;
        routeLayer.clearLayers();
        // Soft shadow underlay + crisp dark-charcoal road route + accent glow start
        L.polyline(coords, {
          color: '#18181b',
          weight: 8,
          opacity: 0.14,
          lineCap: 'round',
          lineJoin: 'round'
        }).addTo(routeLayer);
        L.polyline(coords, {
          color: '#27272a',
          weight: 4.5,
          opacity: 0.9,
          lineCap: 'round',
          lineJoin: 'round'
        }).addTo(routeLayer);
        if (coords.length >= 2) {
          var tailStart = Math.max(0, Math.floor(coords.length * 0.7));
          L.polyline(coords.slice(tailStart), {
            color: '#f97316',
            weight: 4.5,
            opacity: 0.92,
            lineCap: 'round',
            lineJoin: 'round'
          }).addTo(routeLayer);
        }
        if (fitView) {
          var b = L.latLngBounds(coords);
          storeMap.fitBounds(b, { paddingTopLeft: [46, 68], paddingBottomRight: [46, 118], maxZoom: 16 });
        }
      }

      async function pinpointAndGuide(target, shouldFit) {
        if (!target || isNaN(target.lat) || isNaN(target.lng)) return;
        activeTarget = target;
        if (!storeMap || !window.L) return;

        ensureRiderPin();
        if (targetMarker) {
          targetMarker.setLatLng([target.lat, target.lng]);
        } else {
          targetMarker = L.marker([target.lat, target.lng], { icon: makeStoreTargetIcon(), zIndexOffset: 600 }).addTo(storeMap);
        }
        targetMarker.bindPopup('<strong>' + escapeHtml(target.name) + '</strong><br><small>' + escapeHtml(target.address || target.category || '') + '</small>');

        // Highlight active row in list
        document.querySelectorAll('.store-list-row').forEach(function (r) {
          var rLat = parseFloat(r.getAttribute('data-store-lat') || '');
          var rLng = parseFloat(r.getAttribute('data-store-lng') || '');
          var match = (!isNaN(rLat) && !isNaN(rLng) && Math.abs(rLat - target.lat) < 0.0002 && Math.abs(rLng - target.lng) < 0.0002);
          r.classList.toggle('is-selected', match);
        });

        var straightKm = haversineKm(currentLat, currentLng, target.lat, target.lng);
        if (trackerRouteCard) trackerRouteCard.style.display = 'flex';
        if (trackerStoreName) trackerStoreName.textContent = target.name || 'Selected Store';
        if (trackerStoreAddr) trackerStoreAddr.textContent = target.address || target.category || 'Pinned inside service area';
        if (trackerDistVal) trackerDistVal.textContent = formatDistance(straightKm);
        if (trackerEtaVal) trackerEtaVal.textContent = formatEta(straightKm, null);
        if (trackerRouteKicker) trackerRouteKicker.textContent = hasLiveGps ? 'LIVE GPS ROUTE GUIDE' : 'ROUTE GUIDE FROM OPERATING CENTER';

        // Draw immediate fallback guide first so UI responds in 0ms
        var fallbackCoords = buildFallbackPath(currentLat, currentLng, target.lat, target.lng);
        drawRoutePolyline(fallbackCoords, shouldFit !== false);

        // Fetch accurate road route from OSRM (gracefully falls back to stepped guide if blocked/offline)
        try {
          var osrmUrl = 'https://router.project-osrm.org/route/v1/driving/'
            + currentLng.toFixed(6) + ',' + currentLat.toFixed(6) + ';'
            + target.lng.toFixed(6) + ',' + target.lat.toFixed(6)
            + '?overview=full&geometries=geojson';
          var ctrl = new AbortController();
          var timer = setTimeout(function () { ctrl.abort(); }, 4500);
          var res = await fetch(osrmUrl, { signal: ctrl.signal });
          clearTimeout(timer);
          if (res.ok) {
            var json = await res.json();
            if (json && json.routes && json.routes[0] && json.routes[0].geometry && Array.isArray(json.routes[0].geometry.coordinates)) {
              var route = json.routes[0];
              var roadKm = (route.distance || 0) / 1000;
              var roadCoords = route.geometry.coordinates.map(function (c) { return [c[1], c[0]]; });
              if (roadCoords.length >= 2) {
                drawRoutePolyline(roadCoords, shouldFit !== false);
                if (trackerDistVal) trackerDistVal.textContent = formatDistance(roadKm);
                if (trackerEtaVal) trackerEtaVal.textContent = formatEta(roadKm, route.duration || null);
              }
            }
          }
        } catch (e) {
          // Graceful fallback already rendered
        }
      }

      function renderMarkersFromDom() {
        if (!storeMap || !markersLayer || !window.L) return;
        markersLayer.clearLayers();
        ensureRiderPin();
        var firstTarget = null;
        document.querySelectorAll('#localStoreList [data-store-lat]').forEach(function (el) {
          var lat = parseFloat(el.getAttribute('data-store-lat'));
          var lng = parseFloat(el.getAttribute('data-store-lng'));
          if (isNaN(lat) || isNaN(lng)) return;
          var tObj = {
            lat: lat,
            lng: lng,
            name: el.getAttribute('data-store-name') || 'Store',
            address: el.getAttribute('data-store-address') || '',
            category: el.getAttribute('data-store-cat') || ''
          };
          if (!firstTarget || el.classList.contains('is-selected')) {
            firstTarget = tObj;
          }
          var mk = L.marker([lat, lng], { icon: makeSubtleStoreDot() }).addTo(markersLayer);
          mk.on('click', function () { pinpointAndGuide(tObj, true); });
          mk.bindTooltip(tObj.name, { direction: 'top', offset: [0, -6] });
        });

        // Auto-pinpoint and generate route guide immediately if a store matches!
        if (firstTarget) {
          pinpointAndGuide(firstTarget, true);
        }
      }

      function bindLocalRowClicks() {
        document.querySelectorAll('#localStoreList .js-store-pin-row').forEach(function (row) {
          var guide = function () {
            var lat = parseFloat(row.getAttribute('data-store-lat') || '');
            var lng = parseFloat(row.getAttribute('data-store-lng') || '');
            if (isNaN(lat) || isNaN(lng)) {
              setNotice('This store has no map coordinates yet. Click the map to set a location.');
              return;
            }
            pinpointAndGuide({
              lat: lat,
              lng: lng,
              name: row.getAttribute('data-store-name') || 'Store',
              address: row.getAttribute('data-store-address') || '',
              category: row.getAttribute('data-store-cat') || ''
            }, true);
          };
          var btn = row.querySelector('.js-guide-btn');
          if (btn) btn.addEventListener('click', function (ev) { ev.stopPropagation(); guide(); });
          var main = row.querySelector('.store-row-main');
          if (main) main.addEventListener('click', guide);
        });
      }

      if (mapEl && window.L) {
        var tileUrl = storeRoot.getAttribute('data-tile-url') || 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png';
        var tileFallback = storeRoot.getAttribute('data-tile-fallback') || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
        var tileAttr = storeRoot.getAttribute('data-tile-attr') || '&copy; OpenStreetMap &copy; CARTO';
        storeMap = L.map('storeMap', { zoomControl: true }).setView([currentLat, currentLng], 14);
        var tileLayer = L.tileLayer(tileUrl, { attribution: tileAttr, maxZoom: 19 }).addTo(storeMap);
        tileLayer.on('tileerror', function () {
          if (!tileLayer._fellBack && tileFallback !== tileUrl) {
            tileLayer._fellBack = true;
            tileLayer.setUrl(tileFallback);
          }
        });
        routeLayer = L.layerGroup().addTo(storeMap);
        markersLayer = L.layerGroup().addTo(storeMap);
        bindLocalRowClicks();
        renderMarkersFromDom();

        storeMap.on('click', function (ev) {
          if (!isInPhilippines(ev.latlng.lat, ev.latlng.lng)) {
            setNotice('Selected point is outside the Philippines.');
            return;
          }
          updateSearchPin(ev.latlng.lat, ev.latlng.lng, false);
          setNotice('Rider starting point updated on map.');
        });
      } else if (mapEl) {
        mapEl.innerHTML = '<div class="ws-empty" style="padding:24px;">Map unavailable offline. Store search and manual entry remain active.</div>';
      }

      if (btnRecenterRoute) {
        btnRecenterRoute.addEventListener('click', function () {
          if (activeTarget) {
            pinpointAndGuide(activeTarget, true);
          } else if (storeMap) {
            storeMap.setView([currentLat, currentLng], 14);
          }
        });
      }

      // Live Autocomplete Suggestions as Rider Types
      if (storeSearchQ && storeAcList) {
        storeSearchQ.addEventListener('input', debounce(async function () {
          var q = storeSearchQ.value.trim();
          if (q.length < 2) {
            storeAcList.style.display = 'none';
            return;
          }
          try {
            var res = await fetch('index.php?page=stores&action=suggestJson&live=0&q=' + encodeURIComponent(q)
              + '&lat=' + encodeURIComponent(currentLat) + '&lng=' + encodeURIComponent(currentLng));
            var data = await res.json();
            storeAcList.innerHTML = '';
            var items = [];
            (data.local || []).slice(0, 5).forEach(function (st) {
              items.push({
                title: st.name + ' (' + st.category + ')',
                sub: st.address + (st.distance_km !== null && st.distance_km !== undefined ? ' · ' + st.distance_km + ' km' : ''),
                onClick: function () {
                  storeAcList.style.display = 'none';
                  storeSearchQ.value = st.name;
                  if (st.latitude && st.longitude) {
                    pinpointAndGuide({
                      lat: parseFloat(st.latitude),
                      lng: parseFloat(st.longitude),
                      name: st.name,
                      address: st.address || '',
                      category: st.category || ''
                    }, true);
                  } else {
                    document.getElementById('storeSearchForm').submit();
                  }
                }
              });
            });
            items.push({
              title: 'Search & Pinpoint "' + q + '" on Map',
              sub: 'Searches ' + (data.area_label || 'active service area') + ' & generates route guide',
              onClick: function () {
                storeAcList.style.display = 'none';
                scanNearbyStores(true);
              }
            });

            items.forEach(function (it) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'ws-autocomplete-item';
              b.innerHTML = '<strong>' + escapeHtml(it.title) + '</strong><span class="muted" style="font-size:11.5px;">' + escapeHtml(it.sub) + '</span>';
              b.addEventListener('click', it.onClick);
              storeAcList.appendChild(b);
            });
            storeAcList.style.display = 'block';
          } catch (e) {
            storeAcList.style.display = 'none';
          }
        }, 280));

        document.addEventListener('click', function (ev) {
          if (!storeAcList.contains(ev.target) && ev.target !== storeSearchQ) {
            storeAcList.style.display = 'none';
          }
        });
      }

      // Live Bounded Place/Branch Search -> Auto-Pinpoints Top Match & Draws Route Guide!
      async function scanNearbyStores(forcePinFirst) {
        var q = storeSearchQ ? storeSearchQ.value.trim() : '';
        var areaName = storeRoot.getAttribute('data-service-area') || 'your operating area';
        setNotice(q ? 'Pinpointing "' + q + '" within ' + areaName + '...' : '');
        try {
          var url = 'index.php?page=stores&action=discoverJson&lat=' + encodeURIComponent(currentLat)
            + '&lng=' + encodeURIComponent(currentLng)
            + '&q=' + encodeURIComponent(q) + '&live=1';
          var res = await fetch(url);
          var data = await res.json();
          if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Search failed.');
          }

          setNotice(data.notice || '');
          var extSec = document.getElementById('externalPlacesSection');
          var extList = document.getElementById('externalPlacesList');
          if (extSec && extList) {
            extList.innerHTML = '';
            var places = data.external || [];
            if (places.length > 0) {
              extSec.style.display = 'block';
              var firstExtTarget = null;
              places.forEach(function (p) {
                var pLat = parseFloat(p.latitude);
                var pLng = parseFloat(p.longitude);
                var row = document.createElement('div');
                row.className = 'store-list-row store-ext-row';
                if (!isNaN(pLat) && !isNaN(pLng)) {
                  row.setAttribute('data-store-lat', String(pLat));
                  row.setAttribute('data-store-lng', String(pLng));
                }
                var oid = currentOrderId();
                var selectBtnLabel = oid !== '0' ? 'Use' : 'Save';
                row.innerHTML =
                  '<div class="store-row-main">' +
                    '<div class="store-row-title">' +
                      '<strong>' + escapeHtml(p.name) + '</strong>' +
                      (p.distance_km !== undefined && p.distance_km !== null ? '<span class="store-dist-badge mono">' + escapeHtml(p.distance_km) + ' km</span>' : '') +
                    '</div>' +
                    '<div class="muted small">' + escapeHtml(p.category) + ' &middot; ' + escapeHtml(p.address) + '</div>' +
                  '</div>' +
                  '<div class="store-row-actions">' +
                    '<button type="button" class="btn alt sm js-ext-route">Route</button>' +
                    '<button type="button" class="btn sm js-select-ext">' + escapeHtml(selectBtnLabel) + '</button>' +
                  '</div>';

                var guideExt = function () {
                  if (!isNaN(pLat) && !isNaN(pLng)) {
                    pinpointAndGuide({ lat: pLat, lng: pLng, name: p.name, address: p.address, category: p.category }, true);
                  }
                };
                row.querySelector('.js-ext-route').addEventListener('click', function (ev) { ev.stopPropagation(); guideExt(); });
                row.querySelector('.store-row-main').addEventListener('click', guideExt);

                row.querySelector('.js-select-ext').addEventListener('click', function (ev) {
                  ev.stopPropagation();
                  postForm('index.php?page=stores&action=selectExternalForOrder', {
                    _csrf: getCsrfToken(),
                    order_id: currentOrderId(),
                    go_workspace: currentOrderId() !== '0' ? '1' : '0',
                    name: p.name,
                    category: p.category,
                    address: p.address,
                    locality: p.locality || '',
                    latitude: p.latitude || '',
                    longitude: p.longitude || '',
                    contact_no: p.contact_no || '',
                    external_place_id: p.external_place_id || ''
                  });
                });

                extList.appendChild(row);

                if (storeMap && markersLayer && window.L && !isNaN(pLat) && !isNaN(pLng)) {
                  var mk = L.marker([pLat, pLng], { icon: makeSubtleStoreDot() }).addTo(markersLayer);
                  mk.on('click', guideExt);
                  mk.bindTooltip(p.name, { direction: 'top', offset: [0, -6] });
                  if (!firstExtTarget) {
                    firstExtTarget = { lat: pLat, lng: pLng, name: p.name, address: p.address, category: p.category };
                  }
                }
              });

              if (firstExtTarget && (forcePinFirst || !activeTarget)) {
                pinpointAndGuide(firstExtTarget, true);
              }
            } else {
              extSec.style.display = 'none';
            }
          }
        } catch (err) {
          setNotice('Live place directory is unavailable right now. Showing local directory.');
        }
      }

      // Auto-pinpoint live mapped branches whenever a store search query is present
      if (storeSearchQ && storeSearchQ.value.trim().length >= 2 && storeRoot.getAttribute('data-overpass-enabled') === '1') {
        setTimeout(function () { scanNearbyStores(!activeTarget); }, 180);
      }

      // Live Rider GPS Tracking (updates arrow pin & live distance to store)
      var btnUseGps = document.getElementById('btnUseGps');
      if (btnUseGps) {
        btnUseGps.addEventListener('click', function () {
          if (!navigator.geolocation) {
            setNotice('GPS is not supported by this browser.');
            return;
          }
          setNotice('Acquiring live rider GPS location...');
          navigator.geolocation.getCurrentPosition(
            function (pos) {
              if (!isInPhilippines(pos.coords.latitude, pos.coords.longitude)) {
                setNotice('Detected GPS coordinates are outside the Philippines. Keeping your configured operating city.');
                return;
              }
              updateSearchPin(pos.coords.latitude, pos.coords.longitude, true);
              setNotice('Live GPS tracking active. Route guide updated.');
              if (gpsWatchId === null) {
                gpsWatchId = navigator.geolocation.watchPosition(function (wp) {
                  if (isInPhilippines(wp.coords.latitude, wp.coords.longitude)) {
                    updateSearchPin(wp.coords.latitude, wp.coords.longitude, true);
                  }
                }, function () {}, { enableHighAccuracy: true, maximumAge: 5000 });
              }
            },
            function () {
              setNotice('Location permission denied. Using active operating city center.');
            },
            { enableHighAccuracy: true, timeout: 8000 }
          );
        });
      }
    }
  });
})();
