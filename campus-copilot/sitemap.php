<?php
// ============================================================
// Campus Copilot — sitemap.php (Dynamic /sitemap.xml)
// Always generates URLs from APP_URL / SITE_URL / live host.
// Includes only public indexable pages + published articles.
// ============================================================
require_once __DIR__ . '/config.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$base = rtrim(site_base_url(), '/');
$today = date('Y-m-d');

$urls = [
    ['loc' => $base . '/',         'lastmod' => $today, 'changefreq' => 'weekly',  'priority' => '1.0'],
    ['loc' => $base . '/features', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.8'],
    ['loc' => $base . '/about',    'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.7'],
    ['loc' => $base . '/faq',      'lastmod' => $today, 'changefreq' => 'weekly',  'priority' => '0.8'],
    ['loc' => $base . '/contact',  'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $base . '/articles', 'lastmod' => $today, 'changefreq' => 'weekly',  'priority' => '0.8'],
];

// Include published SEO articles when the articles table exists
try {
    $pdo = db();
    $exists = $pdo->query("SHOW TABLES LIKE 'articles'")->fetchColumn();
    if ($exists) {
        $rows = $pdo->query("SELECT slug, DATE(COALESCE(updated_at, created_at)) AS lastmod FROM articles WHERE is_published = 1 ORDER BY created_at DESC")->fetchAll();
        foreach ($rows as $row) {
            $urls[] = [
                'loc' => $base . '/articles/' . rawurlencode($row['slug']),
                'lastmod' => $row['lastmod'] ?: $today,
                'changefreq' => 'monthly',
                'priority' => '0.7',
            ];
        }
    }
} catch (Throwable $e) {
    // Serve static public pages even if DB is temporarily unreachable
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8') . "</loc>\n";
    echo '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1, 'UTF-8') . "</lastmod>\n";
    echo '    <changefreq>' . htmlspecialchars($u['changefreq'], ENT_XML1, 'UTF-8') . "</changefreq>\n";
    echo '    <priority>' . htmlspecialchars($u['priority'], ENT_XML1, 'UTF-8') . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
