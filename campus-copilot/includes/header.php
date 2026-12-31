<?php
// ============================================================
// Campus Copilot — includes/header.php
// Dual layout system:
//   $layout = 'public' -> Top navigation website (Home, Features, About, FAQ, Contact, Auth)
//   $layout = 'app'    -> LMS Sidebar workspace (Dashboard, AI Chat, Timetable, Tools, etc.)
// NO Admin link or button anywhere in public navigation, sidebar, or footer.
// ============================================================
$basePath = $basePath ?? '';
$layout = $layout ?? 'app';

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/notifications.php';

$headerUser = current_user();
$headerUnread = 0;
if ($headerUser) {
    try {
        $headerUnread = unreadNotificationCount(db(), (int) $headerUser['id']);
    } catch (Throwable $e) {
        $headerUnread = 0;
    }
}

$currentScript = basename($_SERVER['PHP_SELF'] ?? '', '.php');
$activeKey = !empty($active) ? $active : ($currentScript === 'index' ? 'home' : $currentScript);

$toolKeys = ['tools', 'gpa', 'planner', 'analyzer', 'explainer', 'fyp', 'scholarships', 'rooms', 'lostfound', 'events', 'complaints', 'digest'];
$isToolPage = in_array($activeKey, $toolKeys, true);

if (!function_exists('nav_attr')) {
    function nav_attr($key, $activeKey)
    {
        return $key === $activeKey ? ' class="active" aria-current="page"' : '';
    }
}

if (!function_exists('svg_icon')) {
    function svg_icon($name)
    {
        $icons = [
            'cap' => '<path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
            'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
            'chat' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
            'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
            'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
            'check' => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
            'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
            'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
            'wallet' => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
            'tools' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
            'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
            'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'menu' => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
            'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
            'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
            'zap' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
            'sun' => '<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>',
            'moon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
        ];
        $path = $icons[$name] ?? '';
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
    }
}

$initials = 'ST';
if ($headerUser && !empty($headerUser['name'])) {
    $parts = preg_split('/\s+/', trim($headerUser['name']));
    $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
}
$indexablePages = ['home', 'features', 'about', 'faq', 'contact', 'articles', 'article'];
$isIndexable = ($layout === 'public') && in_array($activeKey, $indexablePages, true);
// Enable Vercel Edge CDN caching on anonymous GET requests to public pages (excludes contact form with CSRF)
if (
    $isIndexable &&
    $activeKey !== 'contact' &&
    !$headerUser &&
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' &&
    session_status() !== PHP_SESSION_ACTIVE &&
    !headers_sent()
) {
    header('Cache-Control: public, max-age=60, s-maxage=300, stale-while-revalidate=600');
}
$robotsContent = $robotsMeta ?? ($isIndexable ? 'index, follow' : 'noindex, nofollow');
$fullTitle = !empty($seoTitle) ? $seoTitle : (($pageTitle ?? 'Campus Copilot') . ' — ' . SITE_TITLE);
$descContent = !empty($metaDescription) ? $metaDescription : 'Campus Copilot is an independent student project for Minhaj University Lahore students to manage timetables, 75% attendance, deadlines, and smart reminders.';
$siteRoot = site_base_url($basePath);
$canonicalUrl = $siteRoot . '/' . ltrim((string) ($canonicalSlug ?? ($activeKey === 'home' ? '' : $activeKey)), '/');
$ogImageUrl = file_exists(__DIR__ . '/../assets/og-image.png') ? ($siteRoot . '/assets/og-image.png') : ($siteRoot . '/assets/icon-512.png');
$cssHref = file_exists(__DIR__ . '/../assets/style.min.css') ? 'assets/style.min.css' : 'assets/style.css';
$themeInitSrc = file_exists(__DIR__ . '/../assets/theme-init.min.js') ? 'assets/theme-init.min.js' : 'assets/theme-init.js';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo h($fullTitle); ?></title>
<meta name="description" content="<?php echo h($descContent); ?>">
<meta name="robots" content="<?php echo h($robotsContent); ?>">
<?php if (GOOGLE_SITE_VERIFICATION !== ''): ?>
<meta name="google-site-verification" content="<?php echo h(GOOGLE_SITE_VERIFICATION); ?>">
<?php endif; ?>
<?php if ($isIndexable): ?>
<link rel="canonical" href="<?php echo h($canonicalUrl); ?>">
<meta property="og:type" content="<?php echo h($ogType ?? 'website'); ?>">
<meta property="og:site_name" content="Campus Copilot">
<meta property="og:title" content="<?php echo h($fullTitle); ?>">
<meta property="og:description" content="<?php echo h($descContent); ?>">
<meta property="og:url" content="<?php echo h($canonicalUrl); ?>">
<meta property="og:image" content="<?php echo h($ogImageUrl); ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?php echo h($fullTitle); ?>">
<meta name="twitter:description" content="<?php echo h($descContent); ?>">
<meta name="twitter:image" content="<?php echo h($ogImageUrl); ?>">
<?php endif; ?>
<meta name="theme-color" content="#0f2942">
<link rel="manifest" href="<?php echo h($basePath); ?>manifest.json">
<link rel="icon" type="image/svg+xml" href="<?php echo h($basePath); ?>assets/favicon.svg">
<link rel="icon" type="image/png" href="<?php echo h($basePath); ?>assets/icon-192.png">
<link rel="apple-touch-icon" href="<?php echo h($basePath); ?>assets/icon-192.png">
<script src="<?php echo h($basePath . $themeInitSrc); ?>"></script>
<link rel="stylesheet" href="<?php echo h($basePath . $cssHref); ?>">
<?php if (!empty($jsonLd)): ?>
<script type="application/ld+json"><?php echo json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?></script>
<?php endif; ?>
</head>
<body class="<?php echo $layout === 'public' ? 'body-public' : 'body-app'; ?>" data-base-path="<?php echo h($basePath); ?>">

<?php if ($layout === 'public'): ?>
<header class="pub-header">
    <div class="wrap pub-header-inner">
        <a href="<?php echo h(public_url('', $basePath)); ?>" class="brand brand-dark">
            <span class="brand-mark"><?php echo svg_icon('cap'); ?></span>
            <span>
                <strong>Campus Copilot</strong>
                <small>Minhaj University Lahore</small>
            </span>
        </a>

        <button type="button" id="pubMenuToggle" class="icon-btn pub-menu-btn" aria-label="Toggle navigation menu" aria-controls="pubNavDrawer" aria-expanded="false">
            <?php echo svg_icon('menu'); ?>
        </button>

        <div class="pub-nav-drawer" id="pubNavDrawer">
            <nav class="pub-nav" aria-label="Primary">
                <a href="<?php echo h(public_url('', $basePath)); ?>"<?php echo nav_attr('home', $activeKey); ?>>Home</a>
                <a href="<?php echo h(public_url('features', $basePath)); ?>"<?php echo nav_attr('features', $activeKey); ?>>Features</a>
                <a href="<?php echo h(public_url('articles', $basePath)); ?>"<?php echo nav_attr('articles', $activeKey); ?>>Guides</a>
                <a href="<?php echo h(public_url('about', $basePath)); ?>"<?php echo nav_attr('about', $activeKey); ?>>About</a>
                <a href="<?php echo h(public_url('faq', $basePath)); ?>"<?php echo nav_attr('faq', $activeKey); ?>>FAQ</a>
                <a href="<?php echo h(public_url('contact', $basePath)); ?>"<?php echo nav_attr('contact', $activeKey); ?>>Contact</a>
            </nav>

            <div class="pub-actions">
                <button type="button" id="themeToggle" class="theme-toggle" aria-pressed="false" title="Toggle dark mode">
                    <span class="icon-moon"><?php echo svg_icon('moon'); ?></span>
                    <span class="icon-sun"><?php echo svg_icon('sun'); ?></span>
                    <span class="theme-label">Dark</span>
                </button>
                <?php if ($headerUser): ?>
                    <a href="<?php echo h($basePath); ?>dashboard.php" class="btn small">Open Portal</a>
                    <form method="post" action="<?php echo h($basePath); ?>logout.php" class="form-inline">
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="btn secondary small">Sign Out</button>
                    </form>
                <?php else: ?>
                    <a href="<?php echo h($basePath); ?>login.php" class="btn ghost small<?php echo $activeKey === 'login' ? ' active' : ''; ?>">Sign In</a>
                    <a href="<?php echo h($basePath); ?>register.php" class="btn small<?php echo $activeKey === 'register' ? ' active' : ''; ?>">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>
<main class="pub-main">
<?php else: ?>
<div class="app-shell">
    <aside class="sidebar" id="appSidebar" aria-label="Portal Navigation">
        <div class="sidebar-brand">
            <a href="<?php echo h($basePath); ?>dashboard.php" class="brand brand-light">
                <span class="brand-mark"><?php echo svg_icon('cap'); ?></span>
                <span>
                    <strong>Campus Copilot</strong>
                    <small>MUL Student Portal</small>
                </span>
            </a>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-group-label">Overview</div>
            <a href="<?php echo h($basePath); ?>dashboard.php"<?php echo nav_attr('dashboard', $activeKey); ?>>
                <?php echo svg_icon('grid'); ?><span>Dashboard</span>
            </a>
            <a href="<?php echo h($basePath); ?>chat.php"<?php echo nav_attr('chat', $activeKey); ?>>
                <?php echo svg_icon('chat'); ?><span>AI Chat</span>
            </a>
            <a href="<?php echo h($basePath); ?>assignment_helper.php"<?php echo nav_attr('assignment_helper', $activeKey); ?>>
                <?php echo svg_icon('file'); ?><span>Assignment Helper</span>
            </a>
            <a href="<?php echo h($basePath); ?>notifications.php"<?php echo nav_attr('notifications', $activeKey); ?>>
                <?php echo svg_icon('bell'); ?><span>Notifications</span>
                <?php if ($headerUser): ?>
                    <span id="notif-badge" class="sidebar-badge<?php echo $headerUnread <= 0 ? ' is-hidden' : ''; ?>"><?php echo (int) $headerUnread; ?></span>
                <?php endif; ?>
            </a>

            <div class="nav-group-label">Academics</div>
            <a href="<?php echo h($basePath); ?>timetable.php"<?php echo nav_attr('timetable', $activeKey); ?>>
                <?php echo svg_icon('calendar'); ?><span>Timetable</span>
            </a>
            <a href="<?php echo h($basePath); ?>attendance.php"<?php echo nav_attr('attendance', $activeKey); ?>>
                <?php echo svg_icon('check'); ?><span>Attendance</span>
            </a>
            <a href="<?php echo h($basePath); ?>assignments.php"<?php echo nav_attr('assignments', $activeKey); ?>>
                <?php echo svg_icon('file'); ?><span>Assignments</span>
            </a>
            <a href="<?php echo h($basePath); ?>courses.php"<?php echo nav_attr('courses', $activeKey); ?>>
                <?php echo svg_icon('book'); ?><span>Courses</span>
            </a>
            <a href="<?php echo h($basePath); ?>resources.php"<?php echo nav_attr('resources', $activeKey); ?>>
                <?php echo svg_icon('wallet'); ?><span>Fees &amp; Resources</span>
            </a>

            <div class="nav-group-label">Tools &amp; Automation</div>
            <a href="<?php echo h($basePath); ?>import.php"<?php echo nav_attr('import', $activeKey); ?>>
                <?php echo svg_icon('file'); ?><span>Smart Import</span>
            </a>
            <a href="<?php echo h($basePath); ?>email_import.php"<?php echo nav_attr('email_import', $activeKey); ?>>
                <?php echo svg_icon('bell'); ?><span>Email Alerts</span>
            </a>
            <a href="<?php echo h($basePath); ?>automation.php"<?php echo nav_attr('automation', $activeKey); ?>>
                <?php echo svg_icon('zap'); ?><span>Automation</span>
            </a>
            <a href="<?php echo h($basePath); ?>cms.php"<?php echo nav_attr('cms', $activeKey); ?>>
                <?php echo svg_icon('link'); ?><span>MUL CMS Hub</span>
            </a>
            <a href="<?php echo h($basePath); ?>tools.php" class="<?php echo $isToolPage ? 'active' : ''; ?>"<?php echo $isToolPage ? ' aria-current="page"' : ''; ?>>
                <?php echo svg_icon('tools'); ?><span>Tools Hub</span>
            </a>
            <a href="<?php echo h($basePath); ?>portal.php"<?php echo nav_attr('portal', $activeKey); ?>>
                <?php echo svg_icon('shield'); ?><span>Portal Policy</span>
            </a>
            <a href="<?php echo h($basePath); ?>profile.php"<?php echo nav_attr('profile', $activeKey); ?>>
                <?php echo svg_icon('user'); ?><span>Profile</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <?php if ($headerUser): ?>
                <a href="<?php echo h($basePath); ?>profile.php" class="sidebar-user">
                    <span class="avatar-circle"><?php echo h($initials); ?></span>
                    <span class="sidebar-user-meta">
                        <strong><?php echo h($headerUser['name']); ?></strong>
                        <small>Roll #<?php echo h($headerUser['roll_no']); ?></small>
                    </span>
                </a>
                <form method="post" action="<?php echo h($basePath); ?>logout.php">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="sidebar-logout btn ghost btn-full" title="Sign Out">
                        <?php echo svg_icon('logout'); ?><span>Sign Out</span>
                    </button>
                </form>
            <?php else: ?>
                <a href="<?php echo h($basePath); ?>login.php" class="btn btn-full small">Sign In</a>
            <?php endif; ?>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="app-body">
        <header class="app-topbar">
            <div class="app-topbar-left">
                <button type="button" class="icon-btn mobile-menu-btn" id="sidebarToggle" aria-label="Toggle navigation" aria-controls="appSidebar" aria-expanded="false">
                    <?php echo svg_icon('menu'); ?>
                </button>
                <div class="topbar-crumb">
                    <span class="crumb-root">Campus Copilot</span>
                    <span class="crumb-sep">/</span>
                    <span class="crumb-current"><?php echo h($pageTitle ?? 'Portal'); ?></span>
                </div>
            </div>
            <div class="app-topbar-right">
                <button type="button" id="pwaInstallBtn" class="btn secondary small is-hidden">Install App</button>
                <button type="button" id="themeToggle" class="theme-toggle" aria-pressed="false" title="Toggle dark mode">
                    <span class="icon-moon"><?php echo svg_icon('moon'); ?></span>
                    <span class="icon-sun"><?php echo svg_icon('sun'); ?></span>
                    <span class="theme-label">Dark</span>
                </button>
                <a href="<?php echo h($basePath); ?>chat.php" class="btn secondary small">Ask AI Agent</a>
                <a href="<?php echo h($basePath); ?>notifications.php" class="icon-btn notif-icon-btn" aria-label="Notifications">
                    <?php echo svg_icon('bell'); ?>
                    <span id="topbar-notif-badge" class="icon-dot<?php echo $headerUnread <= 0 ? ' is-hidden' : ''; ?>"><?php echo (int) $headerUnread; ?></span>
                </a>
            </div>
        </header>
        <main class="app-main">
<?php endif; ?>
