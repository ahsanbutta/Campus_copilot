<?php
// ============================================================
// Campus Copilot — article.php (Single SEO Guide Page)
// Routed at /articles/<slug>
// ============================================================
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/migrations.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$article = null;
$related = [];

try {
    $pdo = db();
    run_portal_migrations($pdo);
    if ($slug !== '') {
        $st = $pdo->prepare("SELECT * FROM articles WHERE slug = ? AND is_published = 1 LIMIT 1");
        $st->execute([$slug]);
        $article = $st->fetch();
    }
    if ($article) {
        $rel = $pdo->prepare("SELECT slug, title, category, read_minutes FROM articles WHERE is_published = 1 AND id <> ? ORDER BY created_at DESC LIMIT 3");
        $rel->execute([(int) $article['id']]);
        $related = $rel->fetchAll();
    }
} catch (Throwable $e) {
    $article = null;
}

if (!$article) {
    require __DIR__ . '/404.php';
    exit;
}

$basePath = '../';
$layout = 'public';
$active = 'articles';
$ogType = 'article';
$canonicalSlug = 'articles/' . $article['slug'];
$pageTitle = $article['title'];
$seoTitle = $article['title'] . ' — Campus Copilot';
$metaDescription = $article['excerpt'];
$siteRoot = site_base_url($basePath);
$articleUrl = $siteRoot . '/articles/' . rawurlencode($article['slug']);
$jsonLd = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $article['title'],
        'description' => $article['excerpt'],
        'author' => ['@type' => 'Organization', 'name' => 'Campus Copilot (Independent Student Project)'],
        'publisher' => ['@type' => 'Organization', 'name' => 'Campus Copilot'],
        'datePublished' => date('c', strtotime($article['created_at'])),
        'dateModified' => date('c', strtotime($article['updated_at'] ?: $article['created_at'])),
        'mainEntityOfPage' => $articleUrl,
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $siteRoot . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Student Guides', 'item' => $siteRoot . '/articles'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $article['title'], 'item' => $articleUrl],
        ],
    ],
];
require_once __DIR__ . '/includes/header.php';
?>
<section class="pub-section">
    <div class="wrap article-wrap">
        <nav aria-label="Breadcrumb" class="breadcrumb-nav">
            <a href="<?php echo h(public_url('', $basePath)); ?>">Home</a> /
            <a href="<?php echo h(public_url('articles', $basePath)); ?>">Student Guides</a> /
            <span><?php echo h($article['category']); ?></span>
        </nav>

        <article class="card">
            <div class="meta-row article-meta">
                <span class="badge"><?php echo h($article['category']); ?></span>
                <span class="muted"><?php echo (int) $article['read_minutes']; ?> min read · Updated <?php echo h(date('M j, Y', strtotime($article['updated_at'] ?: $article['created_at']))); ?></span>
            </div>
            <h1><?php echo h($article['title']); ?></h1>
            <p class="lead"><?php echo h($article['excerpt']); ?></p>
            <hr>
            <div class="article-body">
                <?php echo $article['content_html']; ?>
            </div>
            <hr>
            <p class="muted article-disclaimer">
                <strong>Disclaimer:</strong> Campus Copilot is an independent student project for Minhaj University Lahore students and is not the official university website. Always verify official policies, deadlines, and fee challans on <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener">cms.mul.edu.pk</a>.
            </p>
        </article>

        <?php if (!empty($related)): ?>
            <div class="article-related">
                <h2>Related Student Guides</h2>
                <div class="grid-3">
                    <?php foreach ($related as $r): ?>
                        <div class="card">
                            <span class="badge"><?php echo h($r['category']); ?></span>
                            <h3 class="article-related-title">
                                <a href="<?php echo h(public_url('articles/' . $r['slug'], $basePath)); ?>"><?php echo h($r['title']); ?></a>
                            </h3>
                            <span class="muted"><?php echo (int) $r['read_minutes']; ?> min read</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
