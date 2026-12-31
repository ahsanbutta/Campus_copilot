<?php
// ============================================================
// Campus Copilot — faq.php (Public FAQ Page)
// Loads FAQs dynamically from the MySQL `faqs` table.
// ============================================================
require_once __DIR__ . '/config.php';
$faqs = [];
$dbError = '';
try {
    $faqs = db()->query("SELECT question, answer, category FROM faqs ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

$faqEntities = [];
foreach ($faqs as $f) {
    $faqEntities[] = [
        '@type' => 'Question',
        'name' => $f['question'],
        'acceptedAnswer' => [
            '@type' => 'Answer',
            'text' => $f['answer'],
        ],
    ];
}

$layout = 'public';
$pageTitle = 'FAQ';
$seoTitle = 'Frequently Asked Questions — Campus Copilot (MUL)';
$metaDescription = 'Answers to common student questions about Campus Copilot, manual CMS assignment submissions, fee challan deadlines, private timetables, and reminders.';
$canonicalSlug = 'faq';
$active = 'faq';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => $faqEntities,
];
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="page-head">
        <div>
            <span class="eyebrow">Help Centre</span>
            <h1 class="page-title">Frequently Asked Questions</h1>
            <p class="subtitle">Answers to common questions about Campus Copilot, CMS submissions, fee challans, and student accounts.</p>
        </div>
        <div class="page-actions">
            <a href="<?php echo h(public_url('contact', $basePath)); ?>" class="btn secondary small">Contact Support</a>
        </div>
    </div>

    <?php if ($dbError): ?>
        <div class="alert error">Unable to load FAQs right now: <?php echo h($dbError); ?></div>
    <?php elseif (!$faqs): ?>
        <div class="card"><p class="subtitle">No FAQs have been published yet.</p></div>
    <?php else: ?>
        <div class="grid-2">
            <?php foreach ($faqs as $f): ?>
                <article class="card">
                    <span class="badge neutral"><?php echo h(ucfirst($f['category'] ?: 'general')); ?></span>
                    <h3><?php echo h($f['question']); ?></h3>
                    <p class="subtitle"><?php echo h($f['answer']); ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="card cta-banner">
        <div>
            <h2>Still have a question?</h2>
            <p class="subtitle">Sign in to ask our 4-agent AI assistant, or send a message through the Contact page.</p>
        </div>
        <div class="btn-row">
            <a href="<?php echo h(public_url('contact', $basePath)); ?>" class="btn on-dark">Contact Us</a>
            <a href="login.php" class="btn on-dark-outline">Sign In</a>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
