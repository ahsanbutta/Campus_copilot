<?php
// ============================================================
// Campus Copilot — articles.php (Public SEO Student Guides)
// ============================================================
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/migrations.php';

$articles = [];
$categories = [];
$selectedCat = trim((string) ($_GET['category'] ?? ''));

try {
    $pdo = db();
    run_portal_migrations($pdo);
    $categories = $pdo->query("SELECT DISTINCT category FROM articles WHERE is_published = 1 ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
    if ($selectedCat !== '') {
        $st = $pdo->prepare("SELECT * FROM articles WHERE is_published = 1 AND category = ? ORDER BY created_at DESC");
        $st->execute([$selectedCat]);
        $articles = $st->fetchAll();
    } else {
        $articles = $pdo->query("SELECT * FROM articles WHERE is_published = 1 ORDER BY created_at DESC")->fetchAll();
    }
} catch (Throwable $e) {
    $articles = [];
}

$layout = 'public';
$active = 'articles';
$canonicalSlug = 'articles';
$pageTitle = 'Student Guides & Articles';
$seoTitle = 'MUL Student Guides & Academic Articles — Campus Copilot';
$metaDescription = 'Practical guides for Minhaj University Lahore students on the 75% attendance rule, CMS submissions, exam preparation, FYP selection, and scholarships.';
$siteRoot = site_base_url();
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $siteRoot . '/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Student Guides', 'item' => $siteRoot . '/articles'],
    ],
];
require_once __DIR__ . '/includes/header.php';
?>
<section class="pub-section">
    <div class="wrap">
        <div class="section-head">
            <span class="eyebrow">Student Guides</span>
            <h1>Academic Guides for Minhaj University Lahore Students</h1>
            <p class="lead">Practical, honest handbooks written for university students—covering attendance rules, safe CMS submissions, study methods, and Final Year Project planning.</p>
        </div>

        <?php if (!empty($categories)): ?>
            <div class="btn-row article-filters">
                <a href="<?php echo h(public_url('articles', $basePath)); ?>" class="btn small <?php echo $selectedCat === '' ? '' : 'ghost'; ?>">All Guides</a>
                <?php foreach ($categories as $cat): ?>
                    <a href="<?php echo h(public_url('articles', $basePath) . '?category=' . urlencode($cat)); ?>" class="btn small <?php echo $selectedCat === $cat ? '' : 'ghost'; ?>"><?php echo h($cat); ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($articles)): ?>
            <div class="card">
                <p>No published guides found yet. Check back soon.</p>
            </div>
        <?php else: ?>
            <div class="grid-3">
                <?php foreach ($articles as $a): ?>
                    <article class="card">
                        <div class="meta-row">
                            <span class="badge"><?php echo h($a['category']); ?></span>
                            <span class="muted"><?php echo (int) $a['read_minutes']; ?> min read</span>
                        </div>
                        <h2 class="article-card-title">
                            <a href="<?php echo h(public_url('articles/' . $a['slug'], $basePath)); ?>"><?php echo h($a['title']); ?></a>
                        </h2>
                        <p class="muted"><?php echo h($a['excerpt']); ?></p>
                        <div class="article-card-cta">
                            <a href="<?php echo h(public_url('articles/' . $a['slug'], $basePath)); ?>" class="btn secondary small">Read Guide</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
