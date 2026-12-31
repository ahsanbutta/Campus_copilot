<?php
// ============================================================
// Campus Copilot — tools.php (LMS Workspace)
// Tools Hub: one organized directory linking to each dedicated tool page.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Tools Hub';
$active = 'tools';
require_once __DIR__ . '/includes/header.php';

$tools = [
    ['title' => 'GPA Calculator & Grade Predictor', 'desc' => 'Compute weighted course scores and calculate exact final-exam marks needed for your target grade.', 'href' => 'gpa.php', 'tag' => 'Academic'],
    ['title' => 'Date-Sheet Study Planner', 'desc' => 'Generate a day-by-day revision schedule from your exam dates and syllabus topics.', 'href' => 'planner.php', 'tag' => 'Study'],
    ['title' => 'Past-Paper Topic Analyzer', 'desc' => 'Paste past examination papers to count topic frequencies and focus on high-yield concepts.', 'href' => 'analyzer.php', 'tag' => 'Study'],
    ['title' => 'Notes Explainer & Quiz', 'desc' => 'Paste lecture notes to extract key bullet summaries and practice with five generated quiz questions.', 'href' => 'explainer.php', 'tag' => 'Study'],
    ['title' => 'FYP Idea Generator', 'desc' => 'Match your technical skills and interests to project ideas and verified faculty supervisors.', 'href' => 'fyp.php', 'tag' => 'Projects'],
    ['title' => 'Scholarship Matcher', 'desc' => 'Filter scholarship options by academic percentage and monthly family income (SAMPLE criteria).', 'href' => 'scholarships.php', 'tag' => 'Finance'],
    ['title' => 'Free-Room Finder', 'desc' => 'Check which campus rooms are currently available based on scheduled slots (SAMPLE data).', 'href' => 'rooms.php', 'tag' => 'Campus'],
    ['title' => 'Lost & Found Board', 'desc' => 'Post lost belongings or report found campus items with status tracking (SAMPLE data).', 'href' => 'lostfound.php', 'tag' => 'Campus'],
    ['title' => 'Campus Events', 'desc' => 'Browse upcoming university events, register online, and track participation certificates (SAMPLE).', 'href' => 'events.php', 'tag' => 'Campus'],
    ['title' => 'Complaints & 3-Day SLA', 'desc' => 'Submit hostel, transport, or administrative complaints with auto-routing and 3-day auto-escalation.', 'href' => 'complaints.php', 'tag' => 'Campus'],
];
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Student Utilities</span>
            <h1 class="page-title">Tools Hub</h1>
            <p class="subtitle">Ten focused academic and campus utilities — each on its own dedicated page.</p>
        </div>
        <a href="digest.php" class="btn secondary small">View Daily Digest</a>
    </div>

    <section class="grid-3">
        <?php foreach ($tools as $t): ?>
            <article class="card tool-card">
                <span class="badge neutral"><?php echo h($t['tag']); ?></span>
                <h3><?php echo h($t['title']); ?></h3>
                <p><?php echo h($t['desc']); ?></p>
                <a href="<?php echo h($t['href']); ?>" class="btn secondary small">Open Tool &rarr;</a>
            </article>
        <?php endforeach; ?>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
