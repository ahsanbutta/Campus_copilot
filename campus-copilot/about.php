<?php
// ============================================================
// Campus Copilot — about.php (Phase 2 Student-Focused Copy)
// Clearly states this is an independent student project.
// ============================================================
$layout = 'public';
$pageTitle = 'About';
$seoTitle = 'About Campus Copilot — Independent Student Project for MUL';
$metaDescription = 'Learn about Campus Copilot, an independent student project created to help Minhaj University Lahore students stay organized alongside cms.mul.edu.pk.';
$canonicalSlug = 'about';
$active = 'about';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="page-head">
        <div>
            <span class="eyebrow">About Campus Copilot</span>
            <h1 class="page-title">Built by Students, for Minhaj University Lahore Students</h1>
            <p class="subtitle">An independent student project designed to make everyday semester management calmer and clearer.</p>
        </div>
    </div>

    <div class="alert warn">
        <strong>Independent Student Project:</strong> Campus Copilot is a student-built academic companion created for Minhaj University Lahore students. It is <strong>not</strong> an official Minhaj University Lahore website and does not replace <code>cms.mul.edu.pk</code>.
    </div>

    <section class="grid-2 reveal">
        <article class="card">
            <h2>Why Campus Copilot Exists</h2>
            <p>University students juggle class schedules, attendance thresholds, assignment deadlines, fee challans, and exam prep across multiple places. Campus Copilot brings your personal semester workflow into one clean space so you always know what is next.</p>
        </article>

        <article class="card">
            <h2>What We Promise</h2>
            <ul class="list">
                <li><strong>Private by Default:</strong> Your timetable, attendance records, notification settings, and drafts belong only to your account.</li>
                <li><strong>Honest Data:</strong> Fee amounts are never guessed, and demonstration entries are clearly labelled <strong>SAMPLE</strong>.</li>
                <li><strong>No Automatic Submissions:</strong> We never ask for your CMS password and never submit anything on your behalf.</li>
            </ul>
        </article>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
