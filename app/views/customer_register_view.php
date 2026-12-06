<?php
$rate = (float) ($currentRate ?? 75.00);
$questions = $recoveryQuestions ?? User::RECOVERY_QUESTIONS;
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
            <h1 class="auth-display">Order locally.<br><span>Track clearly.</span></h1>
            <p class="auth-lead">
                Request groceries, meals, pharmacy items, or errands from local stores — no email address required. Message your rider in real time and keep clean transaction receipts.
            </p>
            <div class="metric-strip">
                <div class="metric-cell">
                    <span class="metric-k">BASE DELIVERY FEE</span>
                    <strong class="metric-v">P<?= number_format($rate, 2) ?></strong>
                </div>
                <div class="metric-cell">
                    <span class="metric-k">RECEIPT RECORD</span>
                    <strong class="metric-v">PDF + Print</strong>
                </div>
            </div>
        </div>

        <div class="auth-aside-foot">
            <span>MEMOLOG Customer Portal</span>
            <span>v3.1</span>
        </div>
    </section>

    <section class="auth-main">
        <div class="auth-topbar">
            <div class="auth-controls">
                <button type="button" class="btn alt sm auth-show-aside-btn" data-toggle-aside>
                    <span data-i18n-text="Show Info">Show Info</span>
                </button>
                <div class="seg" aria-label="Language">
                    <button type="button" data-set-lang="en">EN</button>
                    <button type="button" data-set-lang="fil">FIL</button>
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
                <h2 data-i18n-text="Create Customer Account">Create Customer Account</h2>
                <p>Sign up with a username — email is optional. You can customize your receipt display name anytime in Profile Settings.</p>
            </div>

            <?php if (!empty($errors['db'])): ?>
                <div class="alert-box error"><span><?= htmlspecialchars($errors['db']) ?></span></div>
            <?php endif; ?>

            <form method="post" action="index.php?page=auth&action=storeCustomer" data-validate="true" data-action-loader="Creating account..." novalidate>
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">

                <div class="row g-2" style="margin-bottom:14px;">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="cust_username">Username *</label>
                            <input type="text" id="cust_username" name="username" value="<?= htmlspecialchars($old['username'] ?? '') ?>" placeholder="e.g. maria.santos" autocomplete="username" required>
                            <?php if (!empty($errors['username'])): ?><span class="field-error"><?= htmlspecialchars($errors['username']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="cust_name">Full Name *</label>
                            <input type="text" id="cust_name" name="full_name" value="<?= htmlspecialchars($old['full_name'] ?? '') ?>" placeholder="e.g. Maria Clara Santos" required>
                            <?php if (!empty($errors['full_name'])): ?><span class="field-error"><?= htmlspecialchars($errors['full_name']) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="row g-2" style="margin-bottom:14px;">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="cust_contact">Contact Number *</label>
                            <input type="text" id="cust_contact" name="contact_no" value="<?= htmlspecialchars($old['contact_no'] ?? '') ?>" placeholder="09XX-XXX-XXXX" required>
                            <?php if (!empty($errors['contact_no'])): ?><span class="field-error"><?= htmlspecialchars($errors['contact_no']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="cust_email">Email Address <small class="muted">(Optional)</small></label>
                            <input type="email" id="cust_email" name="email" value="<?= htmlspecialchars($old['email'] ?? '') ?>" placeholder="Optional — leave blank if none">
                            <?php if (!empty($errors['email'])): ?><span class="field-error"><?= htmlspecialchars($errors['email']) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="row g-2" style="margin-bottom:14px;">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="cust_pw">Password * <small class="muted">(8+ chars)</small></label>
                            <input type="password" id="cust_pw" name="password" placeholder="At least 8 characters" autocomplete="new-password" required minlength="8">
                            <?php if (!empty($errors['password'])): ?><span class="field-error"><?= htmlspecialchars($errors['password']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="cust_pw2">Confirm Password *</label>
                            <input type="password" id="cust_pw2" name="confirm_password" placeholder="Repeat password" autocomplete="new-password" required minlength="8">
                            <?php if (!empty($errors['confirm_password'])): ?><span class="field-error"><?= htmlspecialchars($errors['confirm_password']) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:10px;">
                    <label for="cust_rq">Account Recovery Question <small class="muted">(Required if no email provided)</small></label>
                    <select id="cust_rq" name="recovery_question" class="f">
                        <?php foreach ($questions as $qOpt): ?>
                            <option value="<?= htmlspecialchars($qOpt) ?>" <?= (($old['recovery_question'] ?? '') === $qOpt) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($qOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom:18px;">
                    <label for="cust_ra">Recovery Answer</label>
                    <input type="text" id="cust_ra" name="recovery_answer" placeholder="Used to securely reset your password without email" autocomplete="off">
                    <?php if (!empty($errors['recovery_answer'])): ?><span class="field-error"><?= htmlspecialchars($errors['recovery_answer']) ?></span><?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary-cta big">
                    <span>Create Customer Account</span>
                    <svg class="i-sm btn-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
                </button>
            </form>

            <div class="auth-cta-card" style="margin-top:16px;">
                <div>
                    <b>Already have an account?</b>
                    <small>Sign in with your username, email, or passkey.</small>
                </div>
                <a href="index.php?page=auth" class="btn alt sm">Sign In</a>
            </div>
        </div>
    </section>
</div>
