<?php if (empty($hideShell)): ?>
    </main>
</div>
<?php endif; ?>
</div><!-- /.viewport-stage -->

<!-- Bootstrap Confirmation Modal -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="confirmModalTitle">Confirm Action</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"><span class="label-mobile" data-i18n-text="Close">Close</span></button>
            </div>
            <div class="modal-body">
                <p id="confirmModalMessage">Are you sure you want to proceed?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn alt" data-bs-dismiss="modal" data-i18n-text="Cancel">Cancel</button>
                <button type="button" class="btn" id="confirmModalOk" data-i18n-text="Confirm">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<?php if (!empty($loadLeaflet)): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<?php endif; ?>
<script src="assets/js/app.js?v=<?= @filemtime(BASE_PATH . '/public/assets/js/app.js') ?: time() ?>"></script>
<?php if (($_GET['page'] ?? '') === 'portal' && ($_GET['action'] ?? '') === 'create'): ?>
<script src="assets/js/order_wizard.js?v=<?= @filemtime(BASE_PATH . '/public/assets/js/order_wizard.js') ?: time() ?>"></script>
<?php endif; ?>
<?php if (!empty($loadLeaflet) || in_array($_GET['page'] ?? '', ['workspace', 'stores', 'orders', 'portal'], true)): ?>
<script src="assets/js/workspace.js?v=<?= @filemtime(BASE_PATH . '/public/assets/js/workspace.js') ?: time() ?>"></script>
<?php endif; ?>
<?php if (!empty($loadChat) || in_array($_GET['page'] ?? '', ['portal', 'workspace', 'orders'], true)): ?>
<script src="assets/js/chat.js?v=<?= @filemtime(BASE_PATH . '/public/assets/js/chat.js') ?: time() ?>"></script>
<?php endif; ?>
<?php if (empty($hideShell) && !empty($user) && in_array($user['role_name'] ?? '', ['Customer', 'Rider'], true)): ?>
<div id="realtimeToastStack"
     class="rt-toast-stack"
     aria-live="polite"
     aria-atomic="false"
     data-realtime-notifs
     data-user-role="<?= htmlspecialchars((string) ($user['role_name'] ?? '')) ?>"
     data-after-notif-id="<?= (int) ($latestNotifId ?? 0) ?>"></div>
<script src="assets/js/realtime.js?v=<?= @filemtime(BASE_PATH . '/public/assets/js/realtime.js') ?: time() ?>"></script>
<?php endif; ?>
</body>
</html>
