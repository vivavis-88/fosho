<?php
$acct = $account ?? [];
$passkeyList = $passkeys ?? [];
$acctErrors = $errors ?? [];
$acctPreviewParts = [];
if (!empty($acct['rider_code'])) {
    $acctPreviewParts[] = (string) $acct['rider_code'];
}
if (!empty($acct['username'])) {
    $acctPreviewParts[] = '@' . (string) $acct['username'];
} elseif (!empty($acct['email'])) {
    $acctPreviewParts[] = (string) $acct['email'];
}
$acctPreview = implode(' · ', $acctPreviewParts) ?: (string) ($acct['full_name'] ?? 'Edit details');

ob_start();
?>
<!-- Account Information (Dedicated Hover Accordion Row above Appearance Theme) -->
<details class="pref-menu-group pref-menu-group-form" id="accountInfoGroup"<?= !empty($acctErrors) ? ' open' : '' ?>>
    <summary class="pref-menu-row">
        <span class="pref-menu-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </span>
        <div class="pref-menu-title-stack">
            <span class="pref-menu-title" data-i18n-text="Account Information">Account Information</span>
            <small class="muted">Name, rider code, username, email &amp; contact number</small>
        </div>
        <span class="pref-menu-val"><?= htmlspecialchars($acctPreview) ?></span>
        <span class="pref-menu-chev" aria-hidden="true">&#8250;</span>
    </summary>
    <div class="pref-menu-panel">
        <p class="muted small" style="margin-bottom:var(--s4);" data-i18n-text="Email is optional for rider accounts. You can sign in using your email, username, or rider code.">
            Email is optional for rider accounts. You can sign in using your email, username, or rider code.
        </p>

        <form method="post" action="index.php?page=account&action=updateProfile" data-validate="true"
              data-confirm="Save changes to your account details?" data-confirm-title="Update Account" novalidate>
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label data-i18n-text="Full Name">Full Name</label>
                    <input type="text" value="<?= htmlspecialchars($acct['full_name'] ?? '') ?>" disabled>
                </div>

                <?php if (!empty($acct['rider_code'])): ?>
                    <div class="form-group">
                        <label data-i18n-text="Rider Code">Rider Code</label>
                        <input type="text" value="<?= htmlspecialchars($acct['rider_code']) ?>" disabled>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="acct_username" data-i18n-text="Username">Username</label>
                    <input type="text" id="acct_username" name="username"
                           value="<?= htmlspecialchars($acct['username'] ?? '') ?>"
                           placeholder="e.g. nika"
                           pattern="[A-Za-z0-9._\-]{3,50}"
                           data-pattern-msg="Use 3-50 letters, numbers, dots, underscores, or hyphens."
                           data-label="Username">
                    <?php if (!empty($acctErrors['username'])): ?>
                        <span class="field-error"><?= htmlspecialchars($acctErrors['username']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="acct_email" data-i18n-text="Email Address (Optional)">Email Address (Optional)</label>
                    <input type="email" id="acct_email" name="email"
                           value="<?= htmlspecialchars($acct['email'] ?? '') ?>"
                           placeholder="yourname@gmail.com (optional)"
                           data-label="Email">
                    <?php if (!empty($acctErrors['email'])): ?>
                        <span class="field-error"><?= htmlspecialchars($acctErrors['email']) ?></span>
                    <?php endif; ?>
                </div>

                <?php if (Session::isRider()): ?>
                    <div class="form-group">
                        <label for="acct_contact" data-i18n-text="Contact Number *">Contact Number *</label>
                        <input type="text" id="acct_contact" name="contact_no"
                               value="<?= htmlspecialchars($acct['contact_no'] ?? '') ?>"
                               placeholder="0917 123 4567"
                               data-label="Contact number" required>
                        <?php if (!empty($acctErrors['contact_no'])): ?>
                            <span class="field-error"><?= htmlspecialchars($acctErrors['contact_no']) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="btns" style="margin-top:var(--s4);">
                <button type="submit" class="btn" data-i18n-text="Save Changes">Save Changes</button>
            </div>
        </form>
    </div>
</details>
<?php
$prefTopSlotHtml = ob_get_clean();
require BASE_PATH . '/app/views/layout/preferences_card.php';
?>

<div class="card anim-in" id="passkeysSection">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:var(--s3);">
        <div>
            <h2 style="margin:0;" data-i18n-text="Passkeys">Passkeys</h2>
            <p class="muted" style="margin-top:4px;" data-i18n-text="Sign in faster using your device fingerprint, face ID, or security key.">
                Sign in faster using your device fingerprint, face ID, or security key.
            </p>
        </div>
        <span class="cpill <?= !empty($passkeyList) ? 'ok' : 'info' ?>">
            <?= count($passkeyList) ?> <span data-i18n-text="Registered">Registered</span>
        </span>
    </div>

    <div id="passkeyRegisterAlert" class="alert-box" style="display:none;" role="alert">
        <span id="passkeyRegisterAlertText"></span>
    </div>

    <div class="row" style="margin-bottom:var(--s4);">
        <label>
            <span data-i18n-text="Passkey Name (Optional)">Passkey Name (Optional)</span>
            <input type="text" id="newPasskeyName" maxlength="100" placeholder="e.g. My Phone or Laptop">
        </label>
        <button type="button" id="addPasskeyBtn" class="btn" data-i18n-text="Add Passkey">Add Passkey</button>
    </div>

    <?php if (empty($passkeyList)): ?>
        <p class="muted" data-i18n-text="No passkeys registered yet. Add one above to enable passwordless sign-in.">
            No passkeys registered yet. Add one above to enable passwordless sign-in.
        </p>
    <?php else: ?>
        <?php foreach ($passkeyList as $pk): ?>
            <div class="li">
                <div>
                    <b><?= htmlspecialchars($pk['device_name']) ?></b>
                    <small>
                        <span data-i18n-text="Added">Added</span>: <?= date('M d, Y', strtotime($pk['created_at'])) ?>
                        &middot;
                        <span data-i18n-text="Last used">Last used</span>:
                        <?= !empty($pk['last_used_at']) ? date('M d, Y H:i', strtotime($pk['last_used_at'])) : 'Never' ?>
                    </small>
                </div>
                <form method="post" action="index.php?page=account&action=deletePasskey"
                      data-confirm="Remove passkey '<?= htmlspecialchars($pk['device_name']) ?>'?"
                      data-confirm-title="Remove Passkey">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                    <input type="hidden" name="passkey_id" value="<?= (int) $pk['passkey_id'] ?>">
                    <button type="submit" class="btn red sm" data-i18n-text="Remove">Remove</button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
