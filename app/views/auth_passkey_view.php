<?php
$rate = (float) ($currentRate ?? 75.00);
$quota = (int) ($dailyQuota ?? 10);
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
            <h1 class="auth-display" data-i18n-html="passkey_hero">Instant sign-in.<br><span>Built-in security.</span></h1>
            <p class="auth-lead" data-i18n-text="Use your device fingerprint, face recognition, or security key to sign in without typing a password.">
                Use your device fingerprint, face recognition, or security key to sign in without typing a password.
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
                <h2 data-i18n-text="Sign In with a Passkey">Sign In with a Passkey</h2>
                <p data-i18n-text="Enter your email or username (optional), then continue with your saved passkey.">
                    Enter your email or username (optional), then continue with your saved passkey.
                </p>
            </div>

            <div id="passkeyLoginAlert" class="alert-box error" style="display:none;" role="alert">
                <span id="passkeyLoginAlertText"></span>
            </div>

            <div class="form-group" style="margin-bottom:20px;">
                <label for="passkey_identifier" data-i18n-text="Email or username (optional)">Email or username (optional)</label>
                <input type="text" id="passkey_identifier" name="identifier"
                       placeholder="email or username" autocomplete="username webauthn">
            </div>

            <button type="button" id="passkeyLoginBtn" class="btn btn-primary-cta big">
                <span data-i18n-text="Continue with Passkey">Continue with Passkey</span>
                <svg class="i-sm btn-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </button>

            <div class="auth-alt-links">
                <a href="index.php?page=auth" class="text-link" data-i18n-text="Back to password sign-in">Back to password sign-in</a>
                <a href="index.php?page=auth&action=emailCode" class="text-link" data-i18n-text="Sign in with email code">Sign in with email code</a>
            </div>
        </div>
    </section>
</div>
