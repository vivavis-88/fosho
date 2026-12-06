/**
 * MEMOLOG Real-Time Order Conversation & Live State Synchronization Client (v4.1)
 * - Connects via Server-Sent Events (SSE) EVEN while conversation is in Waiting (NotOpen) state!
 * - Instant Waiting -> Active activation on rider acceptance with zero page refresh
 * - Messenger-style animated three-dot typing bubble rendered INSIDE the message stream
 * - Live read/delivered indicators, missed-message recovery on reconnect, zero duplicates
 * - Live DOM synchronization of order status, progress, assigned rider, items, prices, and receipts
 * - Instant automatic read-only closure on Final Receipt or Cancellation Summary confirmation
 * - Simplified composer: ONLY message input + Send button
 */
(function () {
    'use strict';

    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    function esc(str) {
        var d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function formatTime(iso) {
        if (!iso) return '';
        var dt = new Date(iso);
        if (isNaN(dt.getTime())) return '';
        return dt.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    }

    function formatDateTime(iso) {
        if (!iso) return '';
        var dt = new Date(iso);
        if (isNaN(dt.getTime())) return '';
        return dt.toLocaleDateString([], { month: 'short', day: '2-digit', year: 'numeric' }) + ' ' +
            dt.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    }

    function formatMoney(val) {
        var n = parseFloat(val);
        if (isNaN(n)) return '0.00';
        return n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function initWidget(root) {
        var orderId = parseInt(root.dataset.orderId || '0', 10);
        var currentUserId = parseInt(root.dataset.currentUserId || '0', 10);
        var currentRole = root.dataset.currentRole || '';
        var convStatus = root.dataset.convStatus || 'NotOpen';
        var lastId = parseInt(root.dataset.lastId || '0', 10);

        // Connect even when convStatus === 'NotOpen' so Waiting -> Active happens instantaneously!
        if (!orderId) return;

        var waitingBox = root.querySelector('[data-chat-waiting]');
        var msgContainer = root.querySelector('[data-chat-messages]');
        var composer = root.querySelector('[data-chat-composer]');
        var form = root.querySelector('[data-chat-form]');
        var input = root.querySelector('[data-chat-input]');
        var statusPill = root.querySelector('[data-chat-status-pill]');
        var connLabel = root.querySelector('[data-chat-connection]');
        var closedBanner = root.querySelector('[data-chat-closed-banner]');
        var closedReason = root.querySelector('[data-chat-closed-reason]');

        var eventSource = null;
        var wsSocket = null;
        var reconnectTimer = null;
        var typingSendTimer = null;
        var typingIdleTimer = null;
        var remoteTypingExpireTimer = null;
        var currentlySendingTyping = false;
        var typingBubbleEl = null;
        var seenIds = new Set();

        if (msgContainer) {
            msgContainer.querySelectorAll('[data-msg-id]').forEach(function (el) {
                seenIds.add(parseInt(el.dataset.msgId, 10));
            });
            msgContainer.scrollTop = msgContainer.scrollHeight;
        }

        // Messenger-style typing bubble rendered INSIDE the message stream
        function setRemoteTyping(isTyping, label, senderName) {
            clearTimeout(remoteTypingExpireTimer);
            if (!msgContainer) return;

            if (isTyping && convStatus === 'Active') {
                var fallbackLbl = currentRole === 'Customer' ? 'Rider is typing...' : 'Customer is typing...';
                var textLbl = label || fallbackLbl;
                if (senderName && textLbl.indexOf(senderName) === -1) {
                    textLbl = senderName + ' · ' + textLbl;
                }

                if (!typingBubbleEl) {
                    typingBubbleEl = document.createElement('div');
                    typingBubbleEl.className = 'chat-msg theirs chat-typing-bubble';
                    typingBubbleEl.setAttribute('data-chat-typing-bubble', '1');
                }
                typingBubbleEl.innerHTML =
                    '<div class="typing-bubble-inner">' +
                        '<span class="typing-dots" aria-hidden="true"><span></span><span></span><span></span></span>' +
                        '<span class="typing-label">' + esc(textLbl) + '</span>' +
                    '</div>';

                // Always keep typing bubble as the very last item inside the message stream
                msgContainer.appendChild(typingBubbleEl);
                msgContainer.scrollTop = msgContainer.scrollHeight;

                // Safety auto-expire if stop event is missed due to abrupt network drop
                remoteTypingExpireTimer = setTimeout(function () {
                    setRemoteTyping(false, '', '');
                }, 4800);
            } else if (typingBubbleEl) {
                typingBubbleEl.remove();
                typingBubbleEl = null;
            }
        }

        function postTyping(state) {
            if (convStatus !== 'Active' && state) return;
            if (currentlySendingTyping === state && state) return;
            currentlySendingTyping = state;
            fetch('index.php?page=messages&action=typingJson', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify({ order_id: orderId, is_typing: state }),
                keepalive: !state
            }).catch(function () {});
        }

        function stopLocalTyping() {
            clearTimeout(typingIdleTimer);
            clearTimeout(typingSendTimer);
            if (currentlySendingTyping) {
                postTyping(false);
            }
        }

        function activateConversation(payload) {
            if (convStatus === 'Active' || convStatus === 'Closed') return;
            convStatus = 'Active';
            root.dataset.convStatus = 'Active';

            if (waitingBox) waitingBox.style.display = 'none';
            if (closedBanner) closedBanner.style.display = 'none';
            if (msgContainer) msgContainer.style.display = 'flex';
            if (composer) composer.style.display = 'flex';
            if (statusPill) {
                statusPill.textContent = 'Active';
                statusPill.className = 'pill pill-ok';
            }
            if (connLabel) connLabel.textContent = 'Live messaging active';

            if (payload && payload.order) {
                applyOrderState(payload.order);
            }
            if (msgContainer) msgContainer.scrollTop = msgContainer.scrollHeight;
        }

        function lockConversation(reason) {
            convStatus = 'Closed';
            root.dataset.convStatus = 'Closed';
            stopLocalTyping();
            setRemoteTyping(false, '', '');
            if (eventSource) {
                eventSource.close();
                eventSource = null;
            }
            if (wsSocket) {
                try { wsSocket.close(); } catch (e) {}
                wsSocket = null;
            }
            if (waitingBox) waitingBox.style.display = 'none';
            if (composer) composer.remove();
            if (closedBanner) closedBanner.style.display = 'block';
            if (closedReason && reason) closedReason.textContent = reason;
            if (statusPill) {
                statusPill.textContent = 'Closed';
                statusPill.className = 'pill pill-muted';
            }
            if (connLabel) connLabel.textContent = 'Closed & archived (read-only)';

            var supSec = document.getElementById('supportSection');
            if (supSec) supSec.style.display = 'block';
            var cancelSec = document.querySelector('[data-cancel-order-section]');
            if (cancelSec) cancelSec.style.display = 'none';
        }

        // Real-time synchronization of order status, progress, assigned rider, items, and receipts
        function applyOrderState(state) {
            if (!state) return;

            var statusEl = document.querySelector('[data-order-status-pill]');
            if (statusEl && state.status) {
                statusEl.textContent = state.status;
                statusEl.className = 'pill ' + (state.status === 'Delivered' ? 'pill-ok' : (state.status === 'Cancelled' ? 'pill-muted' : 'pill-info'));
            }

            var progBar = document.querySelector('[data-order-progress-bar]');
            if (progBar && typeof state.progress_percent === 'number') {
                progBar.style.width = Math.max(5, Math.min(100, state.progress_percent)) + '%';
            }

            var riderBox = document.querySelector('[data-order-rider-box]');
            if (riderBox) {
                if (state.rider_id && state.rider_name) {
                    riderBox.innerHTML =
                        '<span class="od-label">Assigned Rider</span>' +
                        '<strong>' + esc(state.rider_name) + '</strong>' +
                        '<small class="muted">Rider ID: ' + esc(state.rider_code || '—') + '</small>';
                } else if (state.assignment_status === 'pending_rider' && state.preferred_rider_name) {
                    riderBox.innerHTML =
                        '<span class="od-label">Assigned Rider</span>' +
                        '<strong>Waiting for ' + esc(state.preferred_rider_name) + '</strong>' +
                        '<small class="muted">Opens to all available riders automatically if not accepted in time.</small>';
                } else {
                    riderBox.innerHTML =
                        '<span class="od-label">Assigned Rider</span>' +
                        '<strong>Matching Available Rider</strong>' +
                        '<small class="muted">Open to all available riders in your area.</small>';
                }
            }

            var arrivalEl = document.querySelector('[data-order-arrival-notice]');
            if (arrivalEl && state.customer_arrived_at) {
                arrivalEl.textContent = 'Rider arrived at destination: ' + formatDateTime(state.customer_arrived_at);
                arrivalEl.style.display = 'block';
            }

            if (state.status === 'Delivered' || state.status === 'Cancelled') {
                var handoffBox = document.querySelector('[data-order-handoff-box]');
                if (handoffBox) handoffBox.style.display = 'none';
                var cancelSec = document.querySelector('[data-cancel-order-section]');
                if (cancelSec) cancelSec.style.display = 'none';
                var supSec = document.getElementById('supportSection');
                if (supSec) supSec.style.display = 'block';
            }

            var itemsTbody = document.querySelector('[data-order-items-tbody]');
            if (itemsTbody && Array.isArray(state.items)) {
                var countEl = document.querySelector('[data-order-items-count]');
                if (countEl) countEl.textContent = String(state.items.length);
                itemsTbody.innerHTML = state.items.map(function (it) {
                    var qtyHtml = it.quantity !== null && it.quantity !== undefined
                        ? esc(String(it.quantity).replace(/\.00$/, '') + (it.unit ? ' ' + it.unit : ''))
                        : '—';
                    var priceHtml = '';
                    if (it.actual_price !== null && it.actual_price !== undefined) {
                        priceHtml = '&#8369;' + formatMoney(it.actual_price);
                        if (it.estimated_unit_price !== null && Math.abs(it.actual_price - it.estimated_unit_price) > 0.009) {
                            priceHtml += '<div class="muted small">Est. &#8369;' + formatMoney(it.estimated_unit_price) + '</div>';
                        }
                    } else if (it.estimated_unit_price !== null && it.estimated_unit_price !== undefined) {
                        priceHtml = '<span class="muted">~&#8369;' + formatMoney(it.estimated_unit_price) + '</span>';
                    } else {
                        priceHtml = '<span class="muted small"><em>Price to be confirmed</em></span>';
                    }
                    return '<tr>' +
                        '<td><strong>' + esc(it.item_name) + '</strong>' +
                        (it.preferred_store ? '<div class="muted small">' + esc(it.preferred_store) + '</div>' : '') +
                        (it.substitute_note ? '<div class="txt-warn small">Alternative: ' + esc(it.substitute_note) + '</div>' : '') +
                        '</td>' +
                        '<td class="mono">' + qtyHtml + '</td>' +
                        '<td><span class="pill pill-muted">' + esc(it.status) + '</span></td>' +
                        '<td class="n mono">' + priceHtml + '</td>' +
                        '</tr>';
                }).join('');
            }

            var recWrap = document.querySelector('[data-order-receipts-list]');
            if (recWrap && Array.isArray(state.receipts)) {
                if (state.receipts.length === 0) {
                    recWrap.innerHTML = '<p class="muted small">No receipts generated yet.</p>';
                } else {
                    recWrap.innerHTML = '<div class="receipt-list-stack">' + state.receipts.map(function (rec) {
                        var pillCls = rec.receipt_type === 'final' ? 'pill-ok' : (rec.receipt_type === 'cancellation' ? 'pill-warn' : 'pill-muted');
                        var typeLbl = rec.receipt_type === 'preliminary'
                            ? 'Preliminary Summary'
                            : (rec.receipt_type === 'cancellation' ? 'Cancellation Summary' : ('Final Receipt v' + rec.version_no));
                        return '<div class="receipt-list-row">' +
                            '<div>' +
                                '<div class="d-flex align-items-center gap-2 flex-wrap">' +
                                    '<strong class="mono">' + esc(rec.receipt_number) + '</strong>' +
                                    '<span class="pill ' + pillCls + '">' + esc(typeLbl) + '</span>' +
                                    (rec.confirmed_at ? '<span class="pill pill-info">Confirmed</span>' : '') +
                                '</div>' +
                                '<div class="muted small" style="margin-top:3px;">Issued ' + esc(formatDateTime(rec.issued_at)) +
                                    ' &middot; Total: <span class="mono">&#8369;' + formatMoney(rec.grand_total) + '</span></div>' +
                            '</div>' +
                            '<div class="btns">' +
                                '<a href="index.php?page=receipts&action=view&id=' + rec.receipt_id + '" class="btn alt sm">View / Print</a>' +
                                '<a href="index.php?page=receipts&action=pdf&id=' + rec.receipt_id + '" class="btn alt sm">PDF</a>' +
                            '</div>' +
                        '</div>';
                    }).join('') + '</div>';
                }

                var latestCta = document.querySelector('[data-latest-receipt-cta]');
                if (latestCta && state.receipts[0]) {
                    var r0 = state.receipts[0];
                    var lbl0 = r0.receipt_type === 'preliminary' ? 'Preliminary Summary' : (r0.receipt_type === 'cancellation' ? 'Cancellation Summary' : 'Receipt');
                    latestCta.innerHTML = '<a href="index.php?page=receipts&action=view&id=' + r0.receipt_id + '" class="btn sm">View Latest ' + esc(lbl0) + '</a>';
                }
            }

            var confirmWrap = document.querySelector('[data-receipt-confirm-wrap]');
            if (confirmWrap) {
                var pc = state.pending_confirm_receipt || null;
                if (!pc) {
                    confirmWrap.innerHTML = '';
                } else {
                    var cToken = confirmWrap.dataset.csrf || csrfToken;
                    var isCnl = pc.receipt_type === 'cancellation';
                    confirmWrap.innerHTML =
                        '<div class="alert-box warning receipt-confirm-banner">' +
                            '<div>' +
                                '<strong>' + (isCnl ? 'Cancellation Summary Ready for Confirmation' : 'Order Delivered — Final Receipt Ready') + '</strong>' +
                                '<div class="small" style="margin-top:2px;">Document <strong class="mono">' + esc(pc.receipt_number) + '</strong> ' +
                                    '(Total: <strong class="mono">&#8369;' + formatMoney(pc.grand_total) + '</strong>). ' +
                                    (isCnl ? 'Confirm to finalize cancellation and close the conversation.' : 'Click CONFIRM RECEIVED & RECEIPT once you have received your order to finalize the transaction and close this conversation.') + '</div>' +
                            '</div>' +
                            '<div class="btns">' +
                                '<a href="index.php?page=receipts&action=view&id=' + pc.receipt_id + '" class="btn alt sm">Review Receipt</a>' +
                                '<form method="post" action="index.php?page=receipts&action=confirm" style="margin:0;">' +
                                    '<input type="hidden" name="csrf_token" value="' + esc(cToken) + '">' +
                                    '<input type="hidden" name="receipt_id" value="' + pc.receipt_id + '">' +
                                    '<input type="hidden" name="return_to" value="index.php?page=portal&action=detail&id=' + orderId + '">' +
                                    '<button type="submit" class="btn ok sm">' + (isCnl ? 'Confirm Cancellation Summary' : 'CONFIRM RECEIVED &amp; RECEIPT') + '</button>' +
                                '</form>' +
                            '</div>' +
                        '</div>';
                }
            }
        }

        function appendMessage(msg) {
            if (!msgContainer || !msg || !msg.message_id) return;
            var mid = parseInt(msg.message_id, 10);
            if (seenIds.has(mid)) return;
            seenIds.add(mid);
            if (mid > lastId) lastId = mid;

            // Ensure message stream is visible if a message arrived right after activation
            if (convStatus === 'NotOpen') {
                activateConversation(null);
            }

            var isMine = parseInt(msg.sender_user_id || '0', 10) === currentUserId;
            var isSys = msg.message_type === 'system' || msg.sender_role === 'System';
            if (!isMine && !isSys) {
                setRemoteTyping(false, '', '');
            }

            var div = document.createElement('div');
            div.className = 'chat-msg ' + (isSys ? 'sys' : (isMine ? 'mine' : 'theirs'));
            div.dataset.msgId = String(mid);

            var html = '';
            if (!isSys) {
                html += '<div class="chat-msg-head"><strong>' + esc(msg.sender_name || msg.sender_role) + '</strong>' +
                    '<span>' + esc(formatTime(msg.created_at)) + '</span></div>';
            }
            html += '<div class="chat-msg-body">' + esc(msg.body || '').replace(/\n/g, '<br>') + '</div>';

            if ((msg.message_type === 'substitution_request' || msg.message_type === 'price_change_request') && currentRole === 'Customer' && convStatus === 'Active') {
                html += '<div class="chat-approval-box" data-approval-box="' + mid + '">' +
                    '<button type="button" class="btn ok sm" data-approve-msg="' + mid + '" data-decision="approved">Approve</button>' +
                    '<button type="button" class="btn alt sm" data-approve-msg="' + mid + '" data-decision="declined">Decline</button>' +
                    '</div>';
            }

            if (isMine && !isSys) {
                html += '<div class="chat-msg-ticks">' + (msg.read_at ? 'Read' : 'Delivered') + '</div>';
            }

            div.innerHTML = html;

            // Insert BEFORE the in-stream typing bubble if one is currently shown
            if (typingBubbleEl && typingBubbleEl.parentNode === msgContainer) {
                msgContainer.insertBefore(div, typingBubbleEl);
            } else {
                msgContainer.appendChild(div);
            }
            msgContainer.scrollTop = msgContainer.scrollHeight;
            bindApprovalButtons(div);
        }

        function sendMessage(bodyText) {
            if (convStatus !== 'Active' || !bodyText.trim()) return;
            stopLocalTyping();
            var payload = {
                order_id: orderId,
                body: bodyText.trim(),
                message_type: 'text'
            };
            fetch('index.php?page=messages&action=sendJson', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(payload)
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.ok && data.message) {
                        appendMessage(data.message);
                        if (input) input.value = '';
                    } else if (data && data.error) {
                        if (data.error.toLowerCase().indexOf('closed') !== -1) {
                            lockConversation(data.error);
                        } else {
                            alert(data.error);
                        }
                    }
                })
                .catch(function () {});
        }

        function bindApprovalButtons(scope) {
            scope.querySelectorAll('[data-approve-msg]').forEach(function (btn) {
                if (btn.dataset.bound) return;
                btn.dataset.bound = '1';
                btn.addEventListener('click', function () {
                    var mid = parseInt(btn.dataset.approveMsg || '0', 10);
                    var decision = btn.dataset.decision || 'approved';
                    btn.disabled = true;
                    fetch('index.php?page=messages&action=respondApproval', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': csrfToken
                        },
                        body: JSON.stringify({ order_id: orderId, message_id: mid, decision: decision })
                    })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data && data.ok && data.message) {
                                var box = root.querySelector('[data-approval-box="' + mid + '"]');
                                if (box) {
                                    box.innerHTML = '<span class="pill ' + (decision === 'approved' ? 'pill-ok' : 'pill-warn') + '">' +
                                        (decision === 'approved' ? 'Approved' : 'Declined') + '</span>';
                                }
                                appendMessage(data.message);
                            } else if (data && data.error) {
                                alert(data.error);
                                btn.disabled = false;
                            }
                        })
                        .catch(function () { btn.disabled = false; });
                });
            });
        }

        bindApprovalButtons(root);

        if (form && input) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                sendMessage(input.value);
            });

            input.addEventListener('input', function () {
                if (convStatus !== 'Active') return;
                if (input.value.trim().length > 0) {
                    clearTimeout(typingSendTimer);
                    typingSendTimer = setTimeout(function () { postTyping(true); }, 140);
                    clearTimeout(typingIdleTimer);
                    typingIdleTimer = setTimeout(stopLocalTyping, 2600);
                } else {
                    stopLocalTyping();
                }
            });

            input.addEventListener('blur', stopLocalTyping);
        }

        function connectStream() {
            if (convStatus === 'Closed' || typeof EventSource === 'undefined') return;
            clearTimeout(reconnectTimer);
            if (eventSource) {
                eventSource.close();
                eventSource = null;
            }

            var url = 'index.php?page=messages&action=stream&order_id=' + orderId +
                '&after_id=' + lastId +
                '&conv_state=' + encodeURIComponent(convStatus);
            eventSource = new EventSource(url);

            eventSource.onopen = function () {
                if (connLabel && convStatus === 'Active') {
                    connLabel.textContent = 'Live messaging active';
                }
            };

            eventSource.addEventListener('conversation_activated', function (ev) {
                try {
                    var info = JSON.parse(ev.data);
                    activateConversation(info);
                } catch (err) {
                    activateConversation(null);
                }
            });

            eventSource.addEventListener('message', function (ev) {
                try {
                    var msg = JSON.parse(ev.data);
                    appendMessage(msg);
                } catch (err) {}
            });

            eventSource.addEventListener('typing', function (ev) {
                try {
                    var info = JSON.parse(ev.data);
                    setRemoteTyping(!!info.is_typing, info.label || '', info.name || '');
                } catch (err) {}
            });

            eventSource.addEventListener('read_receipt', function (ev) {
                try {
                    var info = JSON.parse(ev.data);
                    var maxId = parseInt(info.max_read_id || '0', 10);
                    if (maxId > 0 && msgContainer) {
                        msgContainer.querySelectorAll('.chat-msg.mine').forEach(function (el) {
                            var mid = parseInt(el.dataset.msgId || '0', 10);
                            if (mid > 0 && mid <= maxId) {
                                var ticks = el.querySelector('.chat-msg-ticks');
                                if (ticks) ticks.textContent = 'Read';
                            }
                        });
                    }
                } catch (err) {}
            });

            eventSource.addEventListener('order_state', function (ev) {
                try {
                    var snap = JSON.parse(ev.data);
                    applyOrderState(snap);
                    if (snap.conversation_status === 'Active' && convStatus === 'NotOpen') {
                        activateConversation({ order: snap });
                    }
                } catch (err) {}
            });

            eventSource.addEventListener('conversation_closed', function (ev) {
                try {
                    var info = JSON.parse(ev.data);
                    lockConversation(info.closed_reason || 'This conversation has been closed because the final receipt has been confirmed.');
                } catch (err) {
                    lockConversation();
                }
            });

            eventSource.onerror = function () {
                setRemoteTyping(false, '', '');
                if (eventSource) {
                    eventSource.close();
                    eventSource = null;
                }
                if (convStatus !== 'Closed') {
                    if (connLabel && convStatus === 'Active') connLabel.textContent = 'Reconnecting...';
                    reconnectTimer = setTimeout(connectStream, 1500);
                }
            };
        }

        function connectOptionalWs() {
            var wsUrl = root.dataset.wsUrl || '';
            if (!wsUrl || convStatus === 'Closed' || typeof WebSocket === 'undefined') return;
            try {
                wsSocket = new WebSocket(wsUrl + (wsUrl.indexOf('?') === -1 ? '?' : '&') + 'order_id=' + orderId);
                wsSocket.onmessage = function (ev) {
                    try {
                        var pkt = JSON.parse(ev.data);
                        if (!pkt || !pkt.event) return;
                        if (pkt.event === 'conversation_activated') {
                            activateConversation(pkt.payload || null);
                        } else if (pkt.event === 'message' && pkt.payload) {
                            appendMessage(pkt.payload);
                        } else if (pkt.event === 'typing' && pkt.payload) {
                            if (parseInt(pkt.payload.user_id || '0', 10) !== currentUserId) {
                                setRemoteTyping(!!pkt.payload.is_typing, pkt.payload.label || '', pkt.payload.name || '');
                            }
                        } else if (pkt.event === 'conversation_closed' && pkt.payload) {
                            lockConversation(pkt.payload.closed_reason || 'This conversation has been closed because the final receipt has been confirmed.');
                        }
                    } catch (err) {}
                };
                wsSocket.onerror = function () {
                    try { wsSocket.close(); } catch (e) {}
                };
            } catch (e) {}
        }

        if (convStatus !== 'Closed') {
            connectStream();
            connectOptionalWs();
        }

        function cleanupOnLeave() {
            stopLocalTyping();
            clearTimeout(reconnectTimer);
            if (eventSource) { eventSource.close(); eventSource = null; }
            if (wsSocket) { try { wsSocket.close(); } catch (e) {} wsSocket = null; }
        }
        window.addEventListener('beforeunload', cleanupOnLeave);
        window.addEventListener('pagehide', cleanupOnLeave);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-chat-widget]').forEach(initWidget);
    });
})();
