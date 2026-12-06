<?php
$meta = $otpMeta ?? [];
$status = $meta['status'] ?? (!empty($mailSimulated) ? 'simulated' : 'sent');
$fromEmail = (string) ($meta['from_email'] ?? '');
$toMasked = (string) ($meta['masked_email'] ?? ($maskedEmail ?? ''));
$expiresAt = (int) ($meta['expires_at'] ?? (time() + 600));
$mailMessage = (string) ($meta['message'] ?? '');

$statusClass = match ($status) {
    'sent' => 'ok',
    'failed' => 'bad',
    default => 'warn',
};
$statusLabel = match ($status) {
    'sent' => 'Code Sent via Gmail',
    'failed' => 'Delivery Issue',
    default => 'Local Log Mode',
};
?>
<div class="otp-sender-card otp-<?= $statusClass ?>" role="status" aria-live="polite">
    <div class="otp-sender-top">
        <div class="otp-sender-status">
            <span class="otp-dot otp-dot-<?= $statusClass ?>" aria-hidden="true"></span>
            <span class="cpill <?= $statusClass ?>" data-i18n-text="<?= htmlspecialchars($statusLabel) ?>"><?= htmlspecialchars($statusLabel) ?></span>
        </div>
        <div class="otp-timer" data-otp-expires="<?= $expiresAt ?>">
            <span data-i18n-text="Expires in">Expires in</span>
            <strong class="mono" data-otp-countdown>10:00</strong>
        </div>
    </div>

    <div class="otp-route">
        <?php if ($fromEmail !== ''): ?>
            <div class="otp-route-row">
                <span class="otp-route-k" data-i18n-text="From">From</span>
                <span class="otp-route-v mono"><?= htmlspecialchars($fromEmail) ?></span>
            </div>
        <?php endif; ?>
        <div class="otp-route-row">
            <span class="otp-route-k" data-i18n-text="To">To</span>
            <span class="otp-route-v mono"><?= htmlspecialchars($toMasked) ?></span>
        </div>
    </div>

    <?php if ($status === 'simulated'): ?>
        <p class="otp-sender-note" data-i18n-text="SMTP is in local log mode. Check storage/mail_log.txt for your 6-digit code.">
            SMTP is in local log mode. Check storage/mail_log.txt for your 6-digit code.
        </p>
    <?php elseif ($status === 'failed' && $mailMessage !== ''): ?>
        <p class="otp-sender-note otp-note-error"><?= htmlspecialchars($mailMessage) ?></p>
    <?php else: ?>
        <p class="otp-sender-note" data-i18n-text="Check your Gmail inbox (or Spam folder) for the 6-digit verification code.">
            Check your Gmail inbox (or Spam folder) for the 6-digit verification code.
        </p>
    <?php endif; ?>
</div>
