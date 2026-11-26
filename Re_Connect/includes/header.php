<?php
$pageTitle = $pageTitle ?? 'ReConnect';
$user = current_user();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#145b38">
    <title><?= e($pageTitle) ?> · ReConnect</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <script>
        (() => {
            const theme = localStorage.getItem('registrarconnect-theme');
            if (theme === 'dark') document.documentElement.dataset.theme = 'dark';
        })();
    </script>
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <header class="topbar">
            <div class="topbar-title">
                <span class="eyebrow">CELTECH COLLEGE · OLONGAPO CITY</span>
                <h1><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-actions">
                <button class="theme-toggle" type="button" aria-label="Toggle dark mode" title="Toggle dark mode">☾</button>
                <a class="user-chip" href="<?= e(url('modules/profile/index.php')) ?>" aria-label="View profile">
                    <?php if ($photoUrl = profile_photo_url($user['profile_photo'] ?? null)): ?>
                        <img class="avatar avatar-photo" src="<?= e($photoUrl) ?>" alt="">
                    <?php else: ?>
                        <span class="avatar"><?= e(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?></span>
                    <?php endif; ?>
                    <span class="user-details"><strong><?= e($user['name'] ?? 'User') ?></strong><small><?= e(ucfirst($user['role'] ?? 'student')) ?> portal</small></span>
                </a>
            </div>
        </header>
        <div class="page-content">
            <?php foreach (['success', 'error'] as $flashKey): ?>
                <?php if ($message = flash($flashKey)): ?>
                    <div class="alert alert-<?= e($flashKey) ?>" role="status"><?= e($message) ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
