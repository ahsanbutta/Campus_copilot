<?php
// ============================================================
// Campus Copilot — features.php (Phase 2 Student-Focused Copy)
// ============================================================
$layout = 'public';
$pageTitle = 'Features';
$seoTitle = 'Features — Campus Copilot Student Portal (MUL)';
$metaDescription = 'Explore private timetables, 75% attendance alerts, smart email and WhatsApp reminders, calendar export, Assignment Helper, and ten student tools for Minhaj University Lahore.';
$canonicalSlug = 'features';
$active = 'features';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="page-head">
        <div>
            <span class="eyebrow">Student Workspace</span>
            <h1 class="page-title">Everything Built to Keep Your Semester on Track</h1>
            <p class="subtitle">Clean, dedicated pages for every part of university life — without clutter.</p>
        </div>
        <div class="page-actions">
            <a href="register.php" class="btn small">Create Account</a>
            <a href="login.php" class="btn secondary small">Sign In</a>
        </div>
    </div>

    <section class="landing-section reveal">
        <div class="section-head">
            <span class="eyebrow">01 · Daily Essentials</span>
            <h2>Schedule, Attendance &amp; Deadlines</h2>
        </div>
        <div class="grid-3">
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('grid'); ?></div>
                <h3>At-a-Glance Dashboard</h3>
                <p class="subtitle">Today's lectures, pending deadlines with countdowns, attendance percentage, fee due dates, and recent alerts.</p>
            </article>
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('calendar'); ?></div>
                <h3>Private Weekly Timetable</h3>
                <p class="subtitle">Monday–Saturday schedule private to your account, with live "In Progress" and "Up Next" status.</p>
            </article>
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('check'); ?></div>
                <h3>75% Attendance Tracker</h3>
                <p class="subtitle">Mark Present or Absent per class, track per-subject percentages, and get alerted before dropping below 75%.</p>
            </article>
        </div>
    </section>

    <section class="landing-section reveal">
        <div class="section-head">
            <span class="eyebrow">02 · Smart Reminders &amp; AI Help</span>
            <h2>Stay Informed Without Constantly Checking</h2>
        </div>
        <div class="grid-3">
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('bell'); ?></div>
                <h3>Multi-Channel Alerts</h3>
                <p class="subtitle">Choose in-app, email, WhatsApp, or browser chime alerts — with custom lead timing and quiet hours.</p>
            </article>
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('chat'); ?></div>
                <h3>Personal AI Assistant</h3>
                <p class="subtitle">Ask questions about your timetable, attendance, deadlines, fees, or study topics with saved conversation history.</p>
            </article>
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('file'); ?></div>
                <h3>Assignment Helper</h3>
                <p class="subtitle">Upload a draft for grammar, structure, and formatting suggestions with a Before/After view — save only edits you accept.</p>
            </article>
        </div>
    </section>

    <section class="landing-section reveal">
        <div class="section-head">
            <span class="eyebrow">03 · Study &amp; Campus Toolkit</span>
            <h2>Ten Focused Student Tools</h2>
        </div>
        <div class="grid-3">
            <div class="card"><h3>GPA &amp; Grade Predictor</h3><p class="subtitle">See the exact final-exam score required for your target grade.</p></div>
            <div class="card"><h3>Date-Sheet Study Planner</h3><p class="subtitle">Turn exam dates and topics into a balanced daily revision plan.</p></div>
            <div class="card"><h3>Past-Paper Analyzer</h3><p class="subtitle">Spot recurring exam topics from past questions.</p></div>
            <div class="card"><h3>Notes Explainer &amp; Quiz</h3><p class="subtitle">Summarize lecture notes and practice with five quiz questions.</p></div>
            <div class="card"><h3>FYP Ideas &amp; Scholarships</h3><p class="subtitle">Explore project ideas, faculty supervisors, and scholarship filters.</p></div>
            <div class="card"><h3>Campus Utilities</h3><p class="subtitle">Free-Room Finder, Lost &amp; Found board, Campus Events, and 3-day SLA Complaints.</p></div>
        </div>
    </section>

    <section class="card cta-banner reveal">
        <div>
            <h2>Safe by Design — Manual CMS Control</h2>
            <p class="subtitle">Prepare your final files cleanly here, then upload directly on cms.mul.edu.pk yourself.</p>
        </div>
        <a href="register.php" class="btn on-dark">Create Account &rarr;</a>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
