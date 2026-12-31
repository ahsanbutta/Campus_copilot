<?php
// ============================================================
// Campus Copilot — 404.php (Custom Not Found Page)
// ============================================================
http_response_code(404);
$layout = 'public';
$robotsMeta = 'noindex, nofollow';
$pageTitle = 'Page Not Found (404)';
$active = '';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Error 404</span>
                <h1>Page Not Found</h1>
                <p>The page you requested does not exist or may have moved to a clean URL.</p>
            </div>
            <div class="btn-row">
                <a href="<?php echo h(public_url('', $basePath)); ?>" class="btn">Back to Home</a>
                <a href="<?php echo h(public_url('features', $basePath)); ?>" class="btn secondary">Explore Features</a>
                <a href="<?php echo h(public_url('faq', $basePath)); ?>" class="btn ghost">Read FAQ</a>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
