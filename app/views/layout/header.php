<?php
$isAuthPage = !empty($hideShell);
$user = Session::user();
$latestNotifId = (int) ($latestNotifId ?? 0);
$icons = [
    'home' => '<svg class="i" viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/></svg>',
    'notebook' => '<svg class="i" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><line x1="9" y1="7" x2="16" y2="7"/><line x1="9" y1="11" x2="16" y2="11"/></svg>',
    'plus' => '<svg class="i" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>',
    'map' => '<svg class="i" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>',
    'box' => '<svg class="i" viewBox="0 0 24 24"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3.3 7.3 12 12l8.7-4.7M12 22V12"/></svg>',
    'users' => '<svg class="i" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    'user' => '<svg class="i" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    'chart' => '<svg class="i" viewBox="0 0 24 24"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>',
    'sliders' => '<svg class="i" viewBox="0 0 24 24"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/></svg>',
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark" data-device="pc" data-lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(Session::csrfToken()) ?>">
    <title><?= htmlspecialchars($pageTitle ?? 'MEMOLOG') ?> - MEMOLOG</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Sora:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
    <?php if (!empty($loadLeaflet)): ?>
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(BASE_PATH . '/public/assets/css/style.css') ?: time() ?>">
    <script>
        (function(){
            var t = localStorage.getItem('memolog_theme') || 'dark';
            var d = localStorage.getItem('memolog_device') || 'pc';
            var l = localStorage.getItem('memolog_lang') || 'en';
            var ex = localStorage.getItem('memolog_show_examples') === '1' ? '1' : '0';
            document.documentElement.setAttribute('data-theme', t);
            document.documentElement.setAttribute('data-device', d);
            document.documentElement.setAttribute('data-lang', l);
            document.documentElement.setAttribute('data-show-examples', ex);
        })();
    </script>
</head>
<body>
<!-- Minimalist Action Loading Screen (Shown only on Sign In, Sign Up & Confirmations) -->
<div id="pageLoader" class="page-loader is-hidden" aria-live="polite" aria-label="Processing">
    <div class="loader-box">
        <div class="loader-stage">
            <span class="loader-ripple" aria-hidden="true"></span>
            <svg class="loader-ring" viewBox="0 0 64 64" aria-hidden="true">
                <circle class="loader-track" cx="32" cy="32" r="26"></circle>
                <circle class="loader-arc" cx="32" cy="32" r="26"></circle>
            </svg>
            <svg class="loader-check" viewBox="0 0 64 64" aria-hidden="true">
                <circle class="loader-check-ring" cx="32" cy="32" r="26"></circle>
                <path class="loader-check-path" d="M21 33 L29 41 L44 24"></path>
            </svg>
        </div>
        <div class="loader-status" id="loaderStatus">Processing...</div>
    </div>
</div>

<div class="viewport-stage" id="viewportStage">
<?php if (!$isAuthPage): ?>
<div class="app" id="appShell">
    <aside>
        <div class="brand">
            <div class="logo">M</div>
            <b>MEMOLOG</b>
        </div>
        <nav>
            <?php
            $curAction = (string) ($_GET['action'] ?? 'index');
            foreach ($menuItems as $item):
                $itemSpec = (string) $item['page'];
                if (str_contains($itemSpec, '&action=')) {
                    [$itemPage, $itemAction] = explode('&action=', $itemSpec, 2);
                    $isActiveNav = ($currentPage === $itemPage && $curAction === $itemAction);
                } else {
                    $isActiveNav = ($currentPage === $itemSpec && ($itemSpec !== 'portal' || in_array($curAction, ['index', 'detail'], true)));
                }
            ?>
                <a href="index.php?page=<?= htmlspecialchars($itemSpec) ?>"
                   class="<?= $isActiveNav ? 'on' : '' ?>">
                    <?= $icons[$item['icon']] ?? '' ?>
                    <span class="lbl" data-i18n-text="<?= htmlspecialchars($item['label']) ?>"><?= htmlspecialchars($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="foot">
            <button type="button" id="toggleSidebar" title="Collapse sidebar">
                <svg class="i" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg>
                <span class="lbl" data-i18n-text="Collapse">Collapse</span>
            </button>
        </div>
    </aside>
    <main class="main">
        <header>
            <div>
                <h1 data-i18n-text="<?= htmlspecialchars($pageTitle ?? 'MEMOLOG') ?>"><?= htmlspecialchars($pageTitle ?? 'MEMOLOG') ?></h1>
                <?php if (!empty($pageSubtitle)): ?>
                    <p data-i18n-text="<?= htmlspecialchars($pageSubtitle) ?>"><?= htmlspecialchars($pageSubtitle) ?></p>
                <?php endif; ?>
            </div>
            <div class="sp"></div>
            <?php if ($user):
                $hdrRole = (string) ($user['role_name'] ?? '');
                $hdrProfileLink = $hdrRole === 'Customer'
                    ? 'index.php?page=portal&action=profile'
                    : ($hdrRole === 'Rider' ? 'index.php?page=account' : 'index.php?page=settings');
                $hdrParts = preg_split('/\s+/', trim((string) ($user['full_name'] ?? 'U'))) ?: ['U'];
                $hdrInit = strtoupper(mb_substr($hdrParts[0] ?? 'U', 0, 1) . mb_substr($hdrParts[1] ?? '', 0, 1));
            ?>
            <a href="<?= htmlspecialchars($hdrProfileLink) ?>" class="hdr-profile-chip" title="Account, Theme, Language & Sign Out">
                <span class="hdr-profile-avatar" aria-hidden="true"><?= htmlspecialchars($hdrInit) ?></span>
                <span class="hdr-profile-meta">
                    <strong><?= htmlspecialchars((string) ($user['full_name'] ?? '')) ?></strong>
                    <small><?= htmlspecialchars($hdrRole) ?></small>
                </span>
            </a>
            <?php endif; ?>
        </header>

        <?php if (!empty($flash)): ?>
            <div class="alert-box <?= htmlspecialchars($flash['type']) ?>" role="alert">
                <span><?= htmlspecialchars($flash['message']) ?></span>
            </div>
        <?php endif; ?>
<?php endif; ?>
