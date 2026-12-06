<?php
$step = $step ?? 'lookup';
$pending = $pending ?? null;
?>
<div class="auth-split">
    <section class="auth-aside">
        <div class="auth-aside-top">
            <a href="index.php?page=auth" class="auth-brand">
                <span class="auth-mark">M</span>
                <span class="auth-wordmark">MEMOLOG</span>
            </a>
        </div>
        <div class="auth-aside-body anim-in">
            <h1 class="auth-display">Recover your<br><span>account safely.</span></h1>
            <p class="auth-lead">
                Reset your password using your username and security recovery question — no email required.
            </p>
        </div>
        <div class="auth-aside-foot">
            <span>MEMOLOG</span>
            <span>Account Recovery</span>
        </div>
    </section>

    <section class="auth-main">
        <div class="auth-form-wrap auth-form-narrow anim-in">
            <div class="auth-form-head">
                <h2>Account Recovery</h2>
                <p><?= $step === 'lookup' ? 'Enter your username, customer code, or email to locate your recovery question.' : 'Answer your recovery question to set a new password.' ?></p>
            </div>

            <?php if (!empty($flash)): ?>
                <div class="alert-box <?= htmlspecialchars($flash['type']) ?>"><span><?= htmlspecialchars($flash['message']) ?></span></div>
            <?php endif; ?>

            <?php if ($step === 'lookup'): ?>
                <form method="post" action="index.php?page=auth&action=lookupRecovery">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                    <div class="form-group" style="margin-bottom:16px;">
                        <label for="rec_id">Username, Customer Code, or Email *</label>
                        <input type="text" id="rec_id" name="identifier" placeholder="e.g. juan.customer" required>
                    </div>
                    <button type="submit" class="btn btn-primary-cta big">Continue</button>
                </form>
            <?php else: ?>
                <form method="post" action="index.php?page=auth&action=resetRecoveryPassword">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? Session::csrfToken()) ?>">
                    <div class="alert-box" style="margin-bottom:14px;">
                        <span>Account: <strong><?= htmlspecialchars((string) ($pending['display_handle'] ?? '')) ?></strong><br>
                        Question: <strong><?= htmlspecialchars((string) ($pending['question'] ?? '')) ?></strong></span>
                    </div>
                    <div class="form-group" style="margin-bottom:14px;">
                        <label for="rec_ans">Your Answer *</label>
                        <input type="text" id="rec_ans" name="recovery_answer" required autocomplete="off">
                    </div>
                    <div class="form-group" style="margin-bottom:14px;">
                        <label for="rec_pw">New Password * <small class="muted">(8+ chars)</small></label>
                        <input type="password" id="rec_pw" name="new_password" required minlength="8" autocomplete="new-password">
                    </div>
                    <div class="form-group" style="margin-bottom:18px;">
                        <label for="rec_pw2">Confirm New Password *</label>
                        <input type="password" id="rec_pw2" name="confirm_password" required minlength="8" autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-primary-cta big">Reset Password</button>
                    <div style="margin-top:10px;text-align:center;">
                        <a href="index.php?page=auth&action=cancelRecovery" class="text-link small">Try a different username</a>
                    </div>
                </form>
            <?php endif; ?>

            <div class="auth-cta-card" style="margin-top:16px;">
                <div>
                    <b>Remembered your password?</b>
                    <small>Return to the Sign In screen.</small>
                </div>
                <a href="index.php?page=auth" class="btn alt sm">Back to Sign In</a>
            </div>
        </div>
    </section>
</div>
