<?php
$currentPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$isStaff = is_staff();
$navigation = $isStaff
    ? [['Dashboard', 'modules/dashboard/index.php', '⌂'], ['Request queue', 'modules/requests/index.php', '▤'], ['Students', 'modules/students/index.php', '◎'], ['Profile', 'modules/profile/index.php', '◉']]
    : [['Dashboard', 'modules/dashboard/index.php', '⌂'], ['My requests', 'modules/requests/index.php', '▤'], ['Profile', 'modules/profile/index.php', '◉']];
?>
<aside class="sidebar">
    <a class="brand" href="<?= e(url('modules/dashboard/index.php')) ?>" aria-label="ReConnect at Celtech College, Olongapo City">
        <img class="brand-mark" src="<?= e(url('assets/images/celtech-registrarconnect-logo.png')) ?>" alt="Celtech College RegistrarConnect logo"><span class="brand-copy"><span>CELTECH COLLEGE</span><strong>Re<span class="brand-light">Connect</span></strong><small>OLONGAPO CITY · ACADEMIC SERVICES</small></span>
    </a>
    <span class="nav-caption"><?= $isStaff ? 'STAFF WORKSPACE' : 'STUDENT PORTAL' ?></span>
    <nav class="side-nav">
        <?php foreach ($navigation as [$label, $path, $icon]): ?>
            <a class="nav-link <?= strpos($currentPath, $path) !== false ? 'active' : '' ?>" href="<?= e(url($path)) ?>">
                <span class="nav-icon"><?= e($icon) ?></span><?= e($label) ?>
            </a>
        <?php endforeach; ?>
        <?php if (is_admin()): ?>
            <span class="nav-caption nav-caption-spaced">ADMINISTRATION</span>
            <a class="nav-link <?= strpos($currentPath, '/modules/admin/') !== false ? 'active' : '' ?>" href="<?= e(url('modules/admin/index.php')) ?>"><span class="nav-icon">⚙</span>System settings</a>
        <?php endif; ?>
    </nav>
    <div class="sidebar-bottom">
        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
            <?= csrf_field() ?>
            <button class="nav-link logout-link" type="submit" style="width:100%;border:0;background:transparent;text-align:left"><span class="nav-icon">↪</span>Sign out</button>
        </form>
    </div>
</aside>
