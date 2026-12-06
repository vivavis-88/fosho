/**
 * MEMOLOG Global Real-Time Notification Stream & Order Acceptance Popup (v4.1)
 * Streams newly persisted order_notifications via SSE for Customers and Riders
 * without manual page refreshes, with duplicate-popup prevention and direct deep-linking.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'memolog_seen_toasts_v1';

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

    function getSeenSet() {
        try {
            var raw = sessionStorage.getItem(STORAGE_KEY);
            var arr = raw ? JSON.parse(raw) : [];
            return new Set(Array.isArray(arr) ? arr : []);
        } catch (e) {
            return new Set();
        }
    }

    function markSeen(id) {
        try {
            var s = getSeenSet();
            s.add(String(id));
            var list = Array.from(s).slice(-80);
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify(list));
        } catch (e) {}
    }

    document.addEventListener('DOMContentLoaded', function () {
        var stack = document.querySelector('[data-realtime-notifs]');
        if (!stack || typeof EventSource === 'undefined') return;

        var userRole = stack.dataset.userRole || '';
        var lastNotifId = parseInt(stack.dataset.afterNotifId || '0', 10);
        var es = null;
        var reconnectTimer = null;

        function showToast(n) {
            if (!n || !n.notification_id) return;
            var nid = String(n.notification_id);
            var seen = getSeenSet();
            if (seen.has(nid)) return;

            // Avoid popping chat_message toast if user is ALREADY viewing that exact order's live chat
            var activeWidget = document.querySelector('[data-chat-widget]');
            var activeOrderId = activeWidget ? parseInt(activeWidget.dataset.orderId || '0', 10) : 0;
            if (n.notif_type === 'chat_message' && activeOrderId > 0 && parseInt(n.order_id || '0', 10) === activeOrderId) {
                markSeen(nid);
                return;
            }

            markSeen(nid);

            var meta = n.meta || null;
            if (!meta && typeof n.meta_json === 'string' && n.meta_json) {
                try { meta = JSON.parse(n.meta_json); } catch (e) {}
            }

            var isAcceptance = n.notif_type === 'order_accepted';
            var isIncoming = n.notif_type === 'incoming_request';
            var targetUrl = n.link_url || (userRole === 'Customer'
                ? ('index.php?page=portal' + (n.order_id ? '&action=detail&id=' + n.order_id : ''))
                : ('index.php?page=workspace' + (n.order_id ? '&open=' + n.order_id : '')));

            var card = document.createElement('div');
            card.className = 'rt-toast ' + (isAcceptance ? 'rt-toast-accepted' : (isIncoming ? 'rt-toast-incoming' : 'rt-toast-info'));
            card.setAttribute('role', 'status');
            if (n.order_id) {
                card.dataset.orderId = String(n.order_id);
                // Replace any older toast for the exact same order so stacked duplicate popups never occur
                stack.querySelectorAll('.rt-toast[data-order-id="' + String(n.order_id) + '"]').forEach(function (old) {
                    old.remove();
                });
            }
            // Keep at most 2 visible toasts at any time for a clean, calm interface
            while (stack.children.length >= 2 && stack.firstElementChild) {
                stack.firstElementChild.remove();
            }

            var metaRow = '';
            if (isAcceptance && meta) {
                var riderLabel = esc(meta.rider_name || 'Assigned Rider') + (meta.rider_code ? ' (' + esc(meta.rider_code) + ')' : '');
                var codeLabel = meta.order_code ? esc(meta.order_code) : '';
                var timeLabel = formatTime(meta.accepted_at || n.created_at);
                metaRow = '<div class="rt-toast-meta">' +
                    '<span><strong>Rider:</strong> ' + riderLabel + '</span>' +
                    (codeLabel ? '<span>&middot; <strong class="mono">' + codeLabel + '</strong></span>' : '') +
                    (timeLabel ? '<span>&middot; ' + esc(timeLabel) + '</span>' : '') +
                '</div>';
            } else {
                var ts = formatTime(n.created_at);
                if (ts) {
                    metaRow = '<div class="rt-toast-meta"><span>' + esc(ts) + '</span></div>';
                }
            }

            var ctaLabel = isAcceptance ? 'Open Order' : (isIncoming ? 'Review Request' : 'View Order');

            card.innerHTML =
                '<div class="rt-toast-head">' +
                    '<div class="rt-toast-badge-row">' +
                        '<span class="rt-toast-dot" aria-hidden="true"></span>' +
                        '<strong>' + esc(n.title || 'Order Update') + '</strong>' +
                    '</div>' +
                    '<button type="button" class="rt-toast-close" aria-label="Dismiss">&times;</button>' +
                '</div>' +
                '<p class="rt-toast-body">' + esc(n.body || '') + '</p>' +
                metaRow +
                '<div class="rt-toast-actions">' +
                    '<a href="' + esc(targetUrl) + '" class="btn sm">' + esc(ctaLabel) + '</a>' +
                '</div>';

            function dismiss() {
                card.classList.add('is-leaving');
                setTimeout(function () { card.remove(); }, 220);
            }

            card.querySelector('.rt-toast-close')?.addEventListener('click', function (e) {
                e.stopPropagation();
                dismiss();
            });

            // Clicking the notification card itself also navigates directly to the order
            card.addEventListener('click', function (e) {
                if (e.target.closest('button') || e.target.closest('a')) return;
                window.location.href = targetUrl;
            });

            stack.appendChild(card);

            // Auto-dismiss toast after 14s (notification stays persisted in Notification Center)
            setTimeout(dismiss, isAcceptance ? 16000 : 10000);
        }

        function connectUserStream() {
            clearTimeout(reconnectTimer);
            if (es) { es.close(); es = null; }
            var url = 'index.php?page=messages&action=userStream&after_notif_id=' + lastNotifId;
            es = new EventSource(url);

            es.addEventListener('order_notification', function (ev) {
                try {
                    var n = JSON.parse(ev.data);
                    var nid = parseInt(n.notification_id || '0', 10);
                    if (nid > lastNotifId) lastNotifId = nid;
                    showToast(n);
                } catch (err) {}
            });

            es.onerror = function () {
                if (es) { es.close(); es = null; }
                reconnectTimer = setTimeout(connectUserStream, 2200);
            };
        }

        connectUserStream();

        function cleanup() {
            clearTimeout(reconnectTimer);
            if (es) { es.close(); es = null; }
        }
        window.addEventListener('beforeunload', cleanup);
        window.addEventListener('pagehide', cleanup);
    });
})();
