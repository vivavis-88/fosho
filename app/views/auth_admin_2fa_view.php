<?php
$rate = (float) ($currentRate ?? 75.00);
$quota = (int) ($dailyQuota ?? 10);
$maskedEmail = $maskedEmail ?? AuthCode::maskEmail(Config::admin2faEmail());
$mailSimulated = !empty($mailSimulated);
?>
<div class="auth-split">
    <section class="auth-aside">
        <div class="auth-aside-top">
            <a href="index.php?page=auth" class="auth-brand">
                <span class="auth-mark">M</span>
                <span class="auth-wordmark">MEMOLOG</span>
            </a>
            <button type="button" class="auth-aside-close" data-toggle-aside title="Close panel" aria-label="Close panel">
                <svg class="icon-desktop" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
                <span class="label-mobile" data-i18n-text="Close">Close</span>
            </button>
        </div>

        <div class="auth-aside-body anim-in">
            <h1 class="auth-display" data-i18n-html="admin2fa_hero">Verify your access.<br><span>Protect operations.</span></h1>
            <p class="auth-lead" data-i18n-text="Administrator sign-in requires a 6-digit verification code sent to the configured Admin 2FA email.">
                Administrator sign-in requires a 6-digit verification code sent to the configured Admin 2FA email.
            </p>

            <div class="metric-strip">
                <div class="metric-cell">
                    <span class="metric-k" data-i18n-text="RATE / DROP">RATE / DROP</span>
                    <strong class="metric-v">P<?= number_format($rate, 2) ?></strong>
                </div>
                <div class="metric-cell">
                    <span class="metric-k" data-i18n-text="DAILY QUOTA">DAILY QUOTA</span>
                    <strong class="metric-v"><?= $quota ?></strong>
                </div>
            </div>
        </div>

        <div class="auth-aside-foot">
            <span>MEMOLOG</span>
            <span>v2.0</span>
        </div>
    </section>

    <section class="auth-main">
        <div class="auth-topbar">
            <div class="auth-controls">
                <button type="button" class="btn alt sm auth-show-aside-btn" data-toggle-aside>
                    <svg class="i-xs icon-desktop" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/></svg>
                    <span data-i18n-text="Show Info">Show Info</span>
                </button>
                <div class="seg" aria-label="Language">
                    <button type="button" data-set-lang="en">EN</button>
                    <button type="button" data-set-lang="fil">FIL</button>
                </div>
                <div class="seg seg-device" aria-label="Device layout">
                    <button type="button" data-set-device="mobile" title="Mobile"><svg class="i-xs" viewBox="0 0 24 24"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M12 18h.01"/></svg><span data-i18n-text="Mobile">Mobile</span></button>
                    <button type="button" data-set-device="tablet" title="Tablet"><svg class="i-xs" viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M12 17h.01"/></svg><span data-i18n-text="Tablet">Tablet</span></button>
                    <button type="button" data-set-device="pc" title="PC"><svg class="i-xs" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/></svg><span data-i18n-text="PC">PC</span></button>
                </div>
                <div class="seg" aria-label="Theme">
                    <button type="button" data-set-theme="dark">Dark</button>
                    <button type="button" data-set-theme="light">Light</button>
                    <button type="button" data-set-theme="sand">Sand</button>
                </div>
            </div>
        </div>

        <div class="auth-form-wrap auth-form-narrow anim-in">
            <div class="auth-form-head">
                <h2 data-i18n-text="Admin Verification">Admin Verification</h2>
                <p>
                    <span data-i18n-text="Enter the 6-digit code sent to">Enter the 6-digit code sent to</span>
                    <strong><?= htmlspecialchars($maskedEmail) ?></strong>.
                </p>
            </div>

            <?php if (!empty($flash)): ?>
                <div class="alert-box <?= htmlspecialchars($flash['type']) ?>">
                    <span><?= htmlspecialchars($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors['code'])): ?>
                <div class="alert-box error">
                    <span><?= htmlspecialchars($errors['code']) ?></span>
                </div>
            <?php endif; ?>

            <?php require BASE_PATH . '/app/views/partials/otp_sender_card.php'; ?>

            <form method="post" action="index.php?page=auth&action=verifyAdmin2fa" data-validate="true" data-action-loader="Verifying code..." novalidate>
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                <div class="form-group" style="margin-bottom:20px;">
                    <label for="admin_2fa_code" data-i18n-text="6-Digit Verification Code">6-Digit Verification Code</label>
                    <input type="text" id="admin_2fa_code" name="code" class="code-input"
                           inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                           placeholder="000000" data-label="Verification code" required autofocus>
                </div>

                <button type="submit" class="btn btn-primary-cta big">
                    <span data-i18n-text="Verify & Sign In">Verify &amp; Sign In</span>
                    <svg class="i-sm btn-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
                </button>
            </form>

            <div class="auth-alt-actions">
                <form method="post" action="index.php?page=auth&action=resendAdmin2fa" data-action-loader="Sending OTP to Gmail..." style="display:inline;">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                    <button type="submit" class="btn alt sm" data-otp-resend-sent="<?= (int) ($otpMeta['sent_at'] ?? 0) ?>" data-i18n-text="Resend Code">Resend Code</button>
                </form>
                <a href="index.php?page=auth&action=cancelAdmin2fa" class="text-link" data-i18n-text="Back to Sign In">Back to Sign In</a>
            </div>
        </div>
    </section>
</div>
