<?php
$profileName  = (string) ($profileUser['name'] ?? session('user_name') ?? 'User');
$profileEmail = (string) ($profileUser['email'] ?? '');
$profileRole  = (string) ($profileUser['role'] ?? session('user_role') ?? 'Staff');
$photoUrl     = (string) ($profileUser['avatar'] ?? '');
$initials     = strtoupper(substr(preg_replace('/\s+/', '', $profileName) ?: 'U', 0, 2));

$topbarMenus = [];
$walkNav = static function (array $nodes, string $trail = '') use (&$walkNav, &$topbarMenus): void {
    foreach ($nodes as $node) {
        $label = (string) ($node['label'] ?? '');
        $path  = $trail !== '' ? ($trail . ' / ' . $label) : $label;
        if (! empty($node['children'])) {
            $walkNav($node['children'], $path);
            continue;
        }
        if (empty($node['url'])) {
            continue;
        }
        $controller = (string) ($node['controller'] ?? '');
        $topbarMenus[] = [
            'name'       => $label,
            'url'        => $node['url'],
            'icon'       => $node['icon'] ?? 'bi-circle',
            'controller' => $controller,
            'path'       => $path,
            'keywords'   => trim($label . ' ' . $controller . ' ' . $path),
        ];
    }
};
$walkNav($portalNavTree ?? []);
?>
<header class="page-topbar" id="page-topbar">
    <div class="page-topbar__left">
        <button type="button" class="topbar-icon-btn mobile-nav-btn" id="nav-toggle" data-shell-nav-toggle aria-label="Open menu" aria-expanded="false">
            <i class="bi bi-list"></i>
        </button>
        <div class="page-topbar__brand-mini" aria-hidden="true"></div>
    </div>

    <div class="page-topbar__center">
        <div class="topbar-search-wrap">
            <button type="button" class="topbar-icon-btn topbar-search-toggle" data-topbar-search-toggle aria-label="Search menus" title="Search menus" aria-expanded="false" aria-controls="topbar-search">
                <i class="bi bi-search"></i>
            </button>
            <div class="topbar-search" id="topbar-search">
                <div class="topbar-search__shell" id="topbarSearchShell">
                    <span class="topbar-search__icon" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" class="topbar-search__input" id="topbarSearchInput" placeholder="Search menus…" autocomplete="off" aria-label="Search menus">
                    <button type="button" class="topbar-search__clear" id="topbarSearchClear" hidden title="Clear" aria-label="Clear search">
                        <i class="bi bi-x-lg"></i>
                    </button>
                    <span class="topbar-search__hint">Ctrl + K</span>
                    <button type="button" class="topbar-search__close" data-topbar-search-close aria-label="Close search">
                        <i class="bi bi-x-lg"></i>
                    </button>
                    <div class="topbar-search__results" id="topbarSearchResults" hidden></div>
                </div>
            </div>
        </div>
    </div>

    <div class="page-topbar__right">
        <button type="button" class="topbar-icon-btn" id="topbar-density" title="Text size" aria-label="Cycle text size">
            <i class="bi bi-fonts"></i>
        </button>

        <button type="button" class="topbar-icon-btn" id="topbar-list-layout" title="List layout: Auto" aria-label="Cycle list layout">
            <i class="bi bi-grid-3x3-gap"></i>
        </button>

        <button type="button" class="topbar-icon-btn" id="topbar-theme" title="Toggle dark mode" aria-label="Toggle dark mode">
            <i class="bi bi-moon-stars"></i>
        </button>

        <button type="button" class="topbar-icon-btn" id="topbar-fullscreen" title="Fullscreen" aria-label="Fullscreen">
            <i class="bi bi-fullscreen"></i>
        </button>

        <div class="topbar-menu-item profile-nav" id="profile-nav">
            <button type="button" class="topbar-trigger topbar-avatar" id="topbar-profile-btn" aria-label="Profile menu" aria-expanded="false" aria-controls="topbar-profile-panel">
                <?php if ($photoUrl !== ''): ?>
                    <img src="<?= esc($photoUrl) ?>" alt="" class="topbar-avatar-img">
                <?php else: ?>
                    <span><?= esc($initials) ?></span>
                <?php endif; ?>
            </button>
            <div class="topbar-panel topbar-panel--profile topbar-panel--rise" id="topbar-profile-panel" hidden>
                <span class="topbar-panel__nub" aria-hidden="true"></span>
                <div class="topbar-profile-card">
                    <div class="topbar-profile-card__bg" aria-hidden="true"></div>
                    <div class="topbar-profile-card__main">
                        <?php if ($photoUrl !== ''): ?>
                            <span class="topbar-profile-avatar topbar-profile-avatar--photo" aria-hidden="true">
                                <img src="<?= esc($photoUrl) ?>" alt="" class="topbar-avatar-img">
                            </span>
                        <?php else: ?>
                            <span class="topbar-profile-avatar" aria-hidden="true"><?= esc($initials) ?></span>
                        <?php endif; ?>
                        <div class="topbar-profile-card__meta">
                            <strong class="topbar-profile-card__name"><?= esc($profileName) ?></strong>
                            <span class="topbar-panel__pill"><?= esc($profileRole) ?></span>
                            <?php if ($profileEmail !== ''): ?>
                                <span class="topbar-profile-card__email"><?= esc($profileEmail) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="topbar-panel__section topbar-panel__section--profile">
                    <a href="<?= site_url('profile') ?>" class="topbar-action"><span class="topbar-action__ico"><i class="bi bi-person-circle"></i></span><span>My Profile</span></a>
                    <a href="<?= site_url('profile') ?>#change-password" class="topbar-action"><span class="topbar-action__ico"><i class="bi bi-key"></i></span><span>Change password</span></a>
                    <a href="<?= site_url('profile') ?>#sessions" class="topbar-action"><span class="topbar-action__ico"><i class="bi bi-laptop"></i></span><span>Sessions</span></a>
                    <a href="<?= site_url('dashboard') ?>" class="topbar-action"><span class="topbar-action__ico"><i class="bi bi-grid-1x2"></i></span><span>Dashboard</span></a>
                    <div class="topbar-panel__divider"></div>
                    <a href="<?= site_url('logout') ?>" class="topbar-action topbar-action--danger"><span class="topbar-action__ico"><i class="bi bi-box-arrow-right"></i></span><span>Logout</span></a>
                </div>
            </div>
        </div>
    </div>
</header>
<script>
window.__topbarMenuIndex = <?= json_encode($topbarMenus, JSON_UNESCAPED_SLASHES) ?>;
window.__TOPBAR_MENUS__ = window.__topbarMenuIndex;
</script>
