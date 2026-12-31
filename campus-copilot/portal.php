<?php
// ============================================================
// Campus Copilot — portal.php (LMS Workspace)
// Portal Automation Hub: transparent breakdown of what runs
// automatically, what requires permission, and what stays manual.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Portal Automation Hub';
$active = 'portal';
require_once __DIR__ . '/includes/header.php';
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Governance &amp; Transparency</span>
            <h1 class="page-title">Portal Automation Hub</h1>
            <p class="subtitle">Clear boundaries between automatic helpers, permission-gated workflows, and strictly manual university actions.</p>
        </div>
        <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="btn secondary small">Open MUL CMS &rarr;</a>
    </div>

    <section class="grid-3">
        <article class="card">
            <span class="badge ok">Runs Automatically</span>
            <h2>In-App Monitoring &amp; Alerts</h2>
            <ul class="list">
                <li><strong>10-Minute Lecture Reminders:</strong> Generated from your private timetable before each class starts.</li>
                <li><strong>75% Attendance Alerts:</strong> Triggered automatically whenever any subject drops below 75%.</li>
                <li><strong>Assignment Deadline Alerts:</strong> Overdue and upcoming 3-day reminders in your inbox.</li>
                <li><strong>Fee Challan Reminders:</strong> Countdown alerts ahead of your personal fee due dates.</li>
                <li><strong>Complaint Auto-Escalation:</strong> Open complaints older than 3 days automatically escalate.</li>
            </ul>
        </article>

        <article class="card">
            <span class="badge warn">Requires Student Permission</span>
            <h2>Approval-Gated Actions</h2>
            <ul class="list">
                <li><strong>AI Study Drafts:</strong> Generated only after you explicitly confirm both the assignment topic and instructor.</li>
                <li><strong>Upload Permission Queue:</strong> Requires explicit student approval before marking an assignment ready for manual upload.</li>
                <li><strong>Event Registrations &amp; Complaints:</strong> Created only when submitted by you.</li>
            </ul>
            <div class="btn-row">
                <a href="assignments.php" class="btn secondary small">Open Assignments Workflow &rarr;</a>
            </div>
        </article>

        <article class="card">
            <span class="badge danger">Always Manual (Never Automated)</span>
            <h2>Official University Actions</h2>
            <ul class="list">
                <li><strong>CMS Login:</strong> Sign in directly at <code>cms.mul.edu.pk</code>. Campus Copilot never stores or uses your CMS password.</li>
                <li><strong>CMS Assignment Upload:</strong> You always review, format, and upload finalized PDFs yourself on CMS.</li>
                <li><strong>Fee Payment &amp; Challan Upload:</strong> Always verify amounts on CMS, pay via Meezan Bank / Finja / Easypaisa, and upload receipts manually.</li>
            </ul>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
