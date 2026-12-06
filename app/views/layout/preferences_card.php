<?php
$prefUser = Session::user();
?>
<section class="card anim-in pref-menu-card">
    <div class="pref-menu-header">
        <div>
            <h2 data-i18n-text="Settings & Preferences">Settings &amp; Preferences</h2>
            <?php if ($prefUser): ?>
                <span class="muted small"><?= htmlspecialchars((string) ($prefUser['full_name'] ?? '')) ?> &middot; <?= htmlspecialchars((string) ($prefUser['role_name'] ?? '')) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="pref-menu-list">
        <?php if (!empty($prefTopSlotHtml)): ?>
            <?= $prefTopSlotHtml ?>
        <?php endif; ?>

        <!-- Appearance Theme -->
        <details class="pref-menu-group">
            <summary class="pref-menu-row">
                <span class="pref-menu-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                </span>
                <span class="pref-menu-title" data-i18n-text="Appearance Theme">Appearance Theme</span>
                <span class="pref-menu-val" data-pref-val="theme">Dark</span>
                <span class="pref-menu-chev" aria-hidden="true">&#8250;</span>
            </summary>
            <div class="pref-menu-options">
                <button type="button" class="pref-opt-row" data-set-theme="dark">
                    <span class="pref-opt-swatch pref-swatch-dark" aria-hidden="true"></span>
                    <span>Dark</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
                <button type="button" class="pref-opt-row" data-set-theme="light">
                    <span class="pref-opt-swatch pref-swatch-light" aria-hidden="true"></span>
                    <span>Light</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
                <button type="button" class="pref-opt-row" data-set-theme="sand">
                    <span class="pref-opt-swatch pref-swatch-sand" aria-hidden="true"></span>
                    <span>Sand</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
            </div>
        </details>

        <!-- Language -->
        <details class="pref-menu-group">
            <summary class="pref-menu-row">
                <span class="pref-menu-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                </span>
                <span class="pref-menu-title" data-i18n-text="Language">Language</span>
                <span class="pref-menu-val" data-pref-val="lang">English</span>
                <span class="pref-menu-chev" aria-hidden="true">&#8250;</span>
            </summary>
            <div class="pref-menu-options">
                <button type="button" class="pref-opt-row" data-set-lang="en">
                    <span>English (EN)</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
                <button type="button" class="pref-opt-row" data-set-lang="fil">
                    <span>Filipino (FIL)</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
            </div>
        </details>

        <!-- Viewport Layout -->
        <details class="pref-menu-group">
            <summary class="pref-menu-row">
                <span class="pref-menu-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
                </span>
                <span class="pref-menu-title" data-i18n-text="Viewport Layout">Viewport Layout</span>
                <span class="pref-menu-val" data-pref-val="device">PC</span>
                <span class="pref-menu-chev" aria-hidden="true">&#8250;</span>
            </summary>
            <div class="pref-menu-options">
                <button type="button" class="pref-opt-row" data-set-device="pc">
                    <span data-i18n-text="PC">PC</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
                <button type="button" class="pref-opt-row" data-set-device="tablet">
                    <span data-i18n-text="Tablet">Tablet</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
                <button type="button" class="pref-opt-row" data-set-device="mobile">
                    <span data-i18n-text="Mobile">Mobile</span>
                    <span class="pref-opt-check" aria-hidden="true">&#10003;</span>
                </button>
            </div>
        </details>

        <!-- Form Examples & Hints Toggle (Statically OFF by default; turn on only in Settings) -->
        <div class="pref-menu-row pref-menu-row-static">
            <span class="pref-menu-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
            </span>
            <div class="pref-menu-title-stack">
                <span class="pref-menu-title" data-i18n-text="Form Examples & Hints">Form Examples &amp; Hints</span>
                <small class="muted">Show placeholder examples (e.g., sample notes)</small>
            </div>
            <label class="pref-switch" aria-label="Toggle form examples and hints">
                <input type="checkbox" id="toggleExamplesPref" data-toggle-examples>
                <span class="pref-switch-track"></span>
            </label>
        </div>

        <?php if ($prefUser): ?>
        <!-- Sign Out -->
        <a href="index.php?page=auth&action=logout" class="pref-menu-row pref-menu-signout">
            <span class="pref-menu-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            </span>
            <span class="pref-menu-title" data-i18n-text="Sign Out">Sign Out</span>
            <span class="pref-menu-chev" aria-hidden="true">&#8250;</span>
        </a>
        <?php endif; ?>
    </div>
</section>
