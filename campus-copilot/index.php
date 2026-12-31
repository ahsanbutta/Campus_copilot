<?php
// ============================================================
// Campus Copilot — index.php (Phase 2 Redesigned Public Home)
// Student-focused copy, real Dashboard Preview mockup, varied
// section layouts, scroll-reveal, zero developer jargon.
// ============================================================
$layout = 'public';
$pageTitle = 'Home';
$seoTitle = 'Campus Copilot — Student Portal for Minhaj University Lahore';
$metaDescription = 'Organize your semester at Minhaj University Lahore with private timetables, 75% attendance tracking, smart reminders, calendar export, and bilingual AI help. Independent student project.';
$canonicalSlug = '';
$active = 'home';
require_once __DIR__ . '/config.php';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => 'Campus Copilot',
    'url' => site_base_url() . '/',
    'description' => $metaDescription,
    'inLanguage' => 'en',
];
require_once __DIR__ . '/includes/header.php';
$user = current_user();
?>
<div class="wrap">
    <!-- Hero with Real Dashboard Preview -->
    <section class="landing-hero">
        <div>
            <span class="eyebrow">For Minhaj University Lahore Students</span>
            <h1>Never Miss a Lecture, Deadline, or Attendance Warning</h1>
            <p class="landing-lead">
                Keep your weekly timetable, attendance standing, assignments, fee dates, and study tools
                in one calm workspace — with smart reminders before classes start.
            </p>
            <div class="hero-cta">
                <?php if ($user): ?>
                    <a href="<?php echo is_admin() ? 'admin.php' : 'dashboard.php'; ?>" class="btn btn-lg">Open <?php echo is_admin() ? 'Admin Panel' : 'Dashboard'; ?> &rarr;</a>
                    <a href="<?php echo h(public_url('features', $basePath)); ?>" class="btn secondary btn-lg">Explore Features</a>
                <?php else: ?>
                    <a href="register.php" class="btn btn-lg">Create Free Account</a>
                    <a href="login.php" class="btn secondary btn-lg">Student Sign In</a>
                <?php endif; ?>
            </div>
        </div>

        <aside class="hero-preview" aria-label="Student Dashboard Preview">
            <div class="preview-bar">
                <span class="preview-dots" aria-hidden="true"><span></span><span></span><span></span></span>
                <span>Student Dashboard · Sample Preview</span>
            </div>
            <div class="preview-body">
                <div class="preview-kpis">
                    <div class="preview-kpi">
                        <small>Today's Lectures</small>
                        <strong>3 Classes</strong>
                    </div>
                    <div class="preview-kpi">
                        <small>Attendance</small>
                        <strong>85.0% <span class="badge ok">Safe</span></strong>
                    </div>
                    <div class="preview-kpi">
                        <small>Pending Tasks</small>
                        <strong>2 Due Soon</strong>
                    </div>
                    <div class="preview-kpi">
                        <small>Next Fee Due</small>
                        <strong><?php echo h(date('d M Y', strtotime('+14 days'))); ?></strong>
                    </div>
                </div>
                <div class="preview-row">
                    <div>
                        <strong>COMP340 · Parallel Computing</strong>
                        <div class="hint">09:00 – 10:30 · Reminder 10 min before</div>
                    </div>
                    <span class="badge ok">Up Next</span>
                </div>
                <div class="preview-row">
                    <div>
                        <strong>Assignment Helper · Draft Review</strong>
                        <div class="hint">Grammar &amp; structure edits with Before/After diff</div>
                    </div>
                    <span class="badge neutral">Ready</span>
                </div>
            </div>
        </aside>
    </section>

    <!-- Spotlight 1: Proactive Reminders (Split Layout) -->
    <section class="landing-section reveal">
        <div class="card spotlight-band">
            <div>
                <span class="eyebrow">Smart Reminders</span>
                <h2>The Portal Alerts You Before Things Slip</h2>
                <p class="subtitle">
                    Choose email, WhatsApp, or gentle browser alerts — plus your preferred lead time and quiet hours so reminders arrive when they help, never while you sleep.
                </p>
                <div class="pill-list">
                    <span class="pill-item"><?php echo svg_icon('calendar'); ?> Lecture Alerts</span>
                    <span class="pill-item"><?php echo svg_icon('file'); ?> 3d / 1d / Due-Day Deadlines</span>
                    <span class="pill-item"><?php echo svg_icon('check'); ?> 75% Attendance Alerts</span>
                    <span class="pill-item"><?php echo svg_icon('bell'); ?> Quiet Hours</span>
                </div>
            </div>
            <div class="grid-2">
                <div class="card">
                    <div class="feature-icon-box"><?php echo svg_icon('calendar'); ?></div>
                    <h3>Private Timetable</h3>
                    <p class="subtitle">Monday–Saturday schedule visible only to you, with live class status.</p>
                </div>
                <div class="card">
                    <div class="feature-icon-box"><?php echo svg_icon('check'); ?></div>
                    <h3>75% Policy Guard</h3>
                    <p class="subtitle">Mark Present or Absent per lecture and see exact buffer counts.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- 4 Specialist AI Assistants -->
    <section class="landing-section reveal">
        <div class="section-head">
            <span class="eyebrow">Built-In Student Assistant</span>
            <h2>Four Specialist Helpers in One Chat</h2>
            <p class="subtitle">Ask about your classes, deadlines, fees, or study topics and get clear answers from your own schedule.</p>
        </div>
        <div class="grid-4">
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('book'); ?></div>
                <h3>Academic</h3>
                <p class="subtitle">Courses, instructors, timetable, attendance, GPA targets, and exam dates.</p>
            </article>
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('wallet'); ?></div>
                <h3>Finance</h3>
                <p class="subtitle">Fee challan deadlines, Meezan / Finja / Easypaisa steps, and scholarships.</p>
            </article>
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('bell'); ?></div>
                <h3>Campus Life</h3>
                <p class="subtitle">Free classrooms, campus events, Lost &amp; Found, and 3-day SLA complaints.</p>
            </article>
            <article class="card">
                <div class="feature-icon-box"><?php echo svg_icon('file'); ?></div>
                <h3>Study &amp; Writing</h3>
                <p class="subtitle">Revision quizzes, past-paper topics, FYP ideas, and Before/After draft reviews.</p>
            </article>
        </div>
    </section>

    <!-- Spotlight 2: Safe Manual CMS Workflow (Reversed Split Layout) -->
    <section class="landing-section reveal">
        <div class="card spotlight-band reverse">
            <div>
                <span class="eyebrow">You Stay in Full Control</span>
                <h2>Review Edits First — Upload to CMS Yourself</h2>
                <p class="subtitle">
                    Campus Copilot helps you polish grammar, structure, and formatting with a clear side-by-side comparison. We never ask for your CMS password and never submit anything automatically.
                </p>
                <div class="btn-row">
                    <a href="<?php echo h(public_url('features', $basePath)); ?>" class="btn secondary small">Explore All Features &rarr;</a>
                </div>
            </div>
            <div>
                <ol class="list">
                    <li><span class="step-num">01</span> <strong>Create your account</strong> with your university email and add your weekly classes.</li>
                    <li><span class="step-num">02</span> <strong>Track attendance &amp; deadlines</strong> with automatic reminders tailored to your schedule.</li>
                    <li><span class="step-num">03</span> <strong>Polish drafts &amp; submit safely</strong> on <code>cms.mul.edu.pk</code> with a personal submission log.</li>
                </ol>
            </div>
        </div>
    </section>

    <!-- FAQ Teaser -->
    <section class="landing-section reveal">
        <div class="section-head">
            <span class="eyebrow">Quick Answers</span>
            <h2>Frequently Asked Questions</h2>
        </div>
        <div class="grid-2">
            <article class="card">
                <h3>Is this an official Minhaj University Lahore website?</h3>
                <p class="subtitle">No — Campus Copilot is an independent student project built to help MUL students stay organized alongside the official CMS portal (<code>cms.mul.edu.pk</code>).</p>
            </article>
            <article class="card">
                <h3>Will Campus Copilot ever log in to CMS or upload my work?</h3>
                <p class="subtitle">Never. You never enter your CMS password here, and every official assignment submission or fee payment is always completed by you directly on CMS.</p>
            </article>
        </div>
        <div class="btn-row">
            <a href="<?php echo h(public_url('faq', $basePath)); ?>" class="btn secondary small">View All FAQs &rarr;</a>
        </div>
    </section>

    <!-- High-Contrast Bottom Call to Action (fixed for both Light & Dark themes) -->
    <section class="card cta-banner reveal">
        <div>
            <h2>Ready for a calmer, more organized semester?</h2>
            <p class="subtitle">Set up your private timetable and reminders in under two minutes.</p>
        </div>
        <div class="btn-row">
            <?php if ($user): ?>
                <a href="<?php echo is_admin() ? 'admin.php' : 'dashboard.php'; ?>" class="btn on-dark">Open Portal &rarr;</a>
            <?php else: ?>
                <a href="register.php" class="btn on-dark">Create Account</a>
                <a href="login.php" class="btn on-dark-outline">Sign In</a>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
