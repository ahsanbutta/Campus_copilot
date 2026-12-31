<?php
// ============================================================
// Campus Copilot — includes/migrations.php
// Safe, idempotent, non-destructive schema migrations for
// TiDB Cloud (production) and XAMPP MySQL (local).
// ============================================================

if (!function_exists('migration_add_column_if_missing')) {
    function migration_add_column_if_missing(PDO $pdo, $table, $column, $definition)
    {
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $st->execute([$table, $column]);
        if ((int) $st->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            return true;
        }
        return false;
    }
}

function run_portal_migrations(PDO $pdo)
{
    $applied = [];

    // 1. Login rate limiting & lockout tracking
    $pdo->exec("CREATE TABLE IF NOT EXISTS auth_attempts (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        scope VARCHAR(20) NOT NULL DEFAULT 'student',
        email VARCHAR(160) NOT NULL DEFAULT '',
        ip_address VARCHAR(64) NOT NULL DEFAULT '',
        succeeded TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_auth_scope_email (scope, email, created_at),
        INDEX idx_auth_scope_ip (scope, ip_address, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'auth_attempts';

    // 2. Admin security audit log
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_audit_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NULL,
        email VARCHAR(160) NOT NULL DEFAULT '',
        action VARCHAR(80) NOT NULL,
        details TEXT NULL,
        ip_address VARCHAR(64) NOT NULL DEFAULT '',
        user_agent VARCHAR(255) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_audit_action_time (action, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'admin_audit_log';

    // 3. Extend users table for sections, CR role, verification, quiet hours, lead time
    try {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('student','cr','admin') NOT NULL DEFAULT 'student'");
    } catch (Throwable $e) {
        // Ignore if already modified
    }
    migration_add_column_if_missing($pdo, 'users', 'semester', 'TINYINT UNSIGNED NOT NULL DEFAULT 1');
    migration_add_column_if_missing($pdo, 'users', 'section_id', 'INT NULL');
    migration_add_column_if_missing($pdo, 'users', 'email_verified_at', 'DATETIME NULL');
    migration_add_column_if_missing($pdo, 'users', 'email_verify_token', 'VARCHAR(64) NULL');
    migration_add_column_if_missing($pdo, 'users', 'whatsapp_opt_in_at', 'DATETIME NULL');
    migration_add_column_if_missing($pdo, 'users', 'quiet_start', "TIME NOT NULL DEFAULT '23:00:00'");
    migration_add_column_if_missing($pdo, 'users', 'quiet_end', "TIME NOT NULL DEFAULT '06:00:00'");
    migration_add_column_if_missing($pdo, 'users', 'lecture_lead_mins', 'TINYINT UNSIGNED NOT NULL DEFAULT 10');
    $applied[] = 'users_extended';

    // 4. Part 1A: Section-shared academic data
    $pdo->exec("CREATE TABLE IF NOT EXISTS sections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        program VARCHAR(60) NOT NULL,
        semester TINYINT UNSIGNED NOT NULL,
        section_name VARCHAR(20) NOT NULL,
        batch VARCHAR(30) NOT NULL DEFAULT '',
        is_sample TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_section (program, semester, section_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS section_courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_id INT NOT NULL,
        course_code VARCHAR(30) NOT NULL,
        course_name VARCHAR(160) NOT NULL,
        teacher_name VARCHAR(120) NOT NULL DEFAULT 'TBA',
        credit_hours TINYINT UNSIGNED NOT NULL DEFAULT 3,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_sec_course (section_id, course_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS section_timetable (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_id INT NOT NULL,
        day_of_week ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        course_code VARCHAR(30) NOT NULL,
        course_name VARCHAR(160) NOT NULL,
        teacher_name VARCHAR(120) NOT NULL DEFAULT 'TBA',
        room VARCHAR(60) NOT NULL DEFAULT 'TBA',
        is_sample TINYINT(1) NOT NULL DEFAULT 0,
        updated_by INT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_sec_tt_day (section_id, day_of_week, start_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS section_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_id INT NOT NULL,
        course_code VARCHAR(30) NOT NULL,
        title VARCHAR(200) NOT NULL,
        description TEXT NULL,
        due_date DATE NOT NULL,
        max_marks VARCHAR(30) NOT NULL DEFAULT '',
        attachment_url VARCHAR(500) NOT NULL DEFAULT '',
        is_sample TINYINT(1) NOT NULL DEFAULT 0,
        created_by INT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_sec_asgn_due (section_id, due_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS section_announcements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_id INT NOT NULL,
        title VARCHAR(200) NOT NULL,
        body TEXT NOT NULL,
        created_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sec_ann (section_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS section_change_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        section_id INT NOT NULL,
        entity_type VARCHAR(40) NOT NULL,
        entity_id INT NULL,
        action VARCHAR(30) NOT NULL,
        summary VARCHAR(255) NOT NULL,
        changed_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sec_log (section_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS student_assignment_status (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        section_assignment_id INT NOT NULL,
        status ENUM('pending','drafted','permitted','uploaded') NOT NULL DEFAULT 'pending',
        uploaded_at DATETIME NULL,
        marks_obtained VARCHAR(30) NOT NULL DEFAULT '',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_stu_sec_asgn (user_id, section_assignment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'section_shared_tables';

    // 5. Part 1C: Optional email-forwarding alert queue
    $pdo->exec("CREATE TABLE IF NOT EXISTS email_inbound_queue (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        from_email VARCHAR(160) NOT NULL DEFAULT '',
        subject VARCHAR(255) NOT NULL DEFAULT '',
        raw_body TEXT NOT NULL,
        extracted_json TEXT NULL,
        status ENUM('pending','confirmed','dismissed') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email_q_user (user_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'email_inbound_queue';

    // 6. Part 2: AI usage tracking & confirmation-gated actions
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_usage_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        mode VARCHAR(40) NOT NULL DEFAULT 'general',
        model VARCHAR(80) NOT NULL DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'ok',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ai_usage_day (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_pending_actions (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        action_type VARCHAR(50) NOT NULL,
        payload_json TEXT NOT NULL,
        summary VARCHAR(255) NOT NULL,
        status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ai_act_user (user_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'ai_tables';

    // 7. Part 3: Unified notification queue & Web Push subscriptions
    $pdo->exec("CREATE TABLE IF NOT EXISTS notification_queue (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        channel ENUM('in_app','email','whatsapp','push') NOT NULL,
        recipient VARCHAR(255) NOT NULL DEFAULT '',
        subject VARCHAR(255) NOT NULL DEFAULT '',
        body TEXT NOT NULL,
        dedupe_key VARCHAR(190) NOT NULL,
        status ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
        scheduled_at DATETIME NOT NULL,
        sent_at DATETIME NULL,
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        error TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_nq_dedupe (dedupe_key),
        INDEX idx_nq_status_sched (status, scheduled_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS push_subscriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        endpoint VARCHAR(500) NOT NULL,
        p256dh VARCHAR(255) NOT NULL,
        auth_key VARCHAR(255) NOT NULL,
        user_agent VARCHAR(255) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_push_user_ep (user_id, endpoint(191))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS automation_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        started_at DATETIME NOT NULL,
        duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
        jobs_ran INT UNSIGNED NOT NULL DEFAULT 0,
        created_count INT UNSIGNED NOT NULL DEFAULT 0,
        email_sent INT UNSIGNED NOT NULL DEFAULT 0,
        whatsapp_sent INT UNSIGNED NOT NULL DEFAULT 0,
        push_sent INT UNSIGNED NOT NULL DEFAULT 0,
        in_app_sent INT UNSIGNED NOT NULL DEFAULT 0,
        failed_count INT UNSIGNED NOT NULL DEFAULT 0,
        skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
        top_errors TEXT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'ok',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_autolog_time (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'notification_queue_and_push';

    // 8. Part 4: SEO Articles / Student Guides
    $pdo->exec("CREATE TABLE IF NOT EXISTS articles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(160) NOT NULL UNIQUE,
        title VARCHAR(220) NOT NULL,
        category VARCHAR(60) NOT NULL DEFAULT 'Academic Guide',
        excerpt VARCHAR(320) NOT NULL,
        content_html MEDIUMTEXT NOT NULL,
        read_minutes TINYINT UNSIGNED NOT NULL DEFAULT 4,
        is_published TINYINT(1) NOT NULL DEFAULT 1,
        author_name VARCHAR(100) NOT NULL DEFAULT 'Campus Copilot Editorial',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_articles_pub (is_published, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'articles';

    // 9. Part 5: Password reset & Remember-Me tokens
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token_hash VARCHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        selector VARCHAR(32) NOT NULL UNIQUE,
        validator_hash VARCHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_rem_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'account_security_tables';

    // 9B. Part 2 & Part 3: Strict per-user isolation on all private tables + persistent file_blobs
    foreach (['assignments', 'upload_queue', 'fees', 'grades', 'complaints', 'courses', 'exams', 'lost_found', 'event_registrations'] as $privTbl) {
        try {
            migration_add_column_if_missing($pdo, $privTbl, 'user_id', 'INT NULL');
        } catch (Throwable $e) {
            // Table may not exist yet on fresh DB
        }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS file_blobs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        review_id INT NULL,
        filename VARCHAR(255) NOT NULL,
        mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
        content MEDIUMBLOB NOT NULL,
        size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_blobs_user (user_id, review_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied[] = 'per_user_isolation_and_file_blobs';

    // Seed clean empty section shells (NO personal courses, teachers, or timetables)
    $secCheck = $pdo->query("SELECT COUNT(*) FROM sections")->fetchColumn();
    if ((int) $secCheck === 0) {
        $pdo->prepare(
            "INSERT IGNORE INTO sections (program, semester, section_name, batch, is_sample)
             VALUES ('BSCS', 4, 'A', '2024-2028', 0),
                    ('BSCS', 4, 'B', '2024-2028', 0),
                    ('BSSE', 4, 'A', '2024-2028', 0),
                    ('BSIT', 4, 'A', '2024-2028', 0)"
        )->execute();
        $applied[] = 'seeded_sections';
    }

    // Seed 6 genuinely useful, original MUL student guides (zero invented university facts)
    $artCount = (int) $pdo->query("SELECT COUNT(*) FROM articles")->fetchColumn();
    if ($artCount === 0) {
        $seedArticles = [
            [
                'slug' => 'how-the-75-percent-attendance-rule-works',
                'title' => 'How the 75% Attendance Rule Works (and How to Calculate Your Safe Buffer)',
                'category' => 'Attendance & Policy',
                'excerpt' => 'Understand how university 75% minimum attendance thresholds are calculated per course and how many classes you can safely miss without risking exam eligibility.',
                'read_minutes' => 4,
                'content_html' => '<p>Most Pakistani universities, including programs at Minhaj University Lahore, require students to maintain at least <strong>75% attendance</strong> in every course to sit for final examinations. Missing even two unlogged weeks can quietly push a subject below the cutoff.</p>
<h2>How to Calculate Your Exact Buffer</h2>
<p>Attendance percentage is calculated as <code>(Attended Lectures / Total Conducted Lectures) × 100</code>. If a 3-credit-hour course meets 32 times in a semester, you must attend at least 24 classes—meaning your maximum safe absence allowance for the entire semester is 8 lectures.</p>
<h2>Why Tracking Weekly Matters</h2>
<ul><li><strong>Catch drops early:</strong> Recovering from 65% in week 12 requires attending almost every remaining session consecutively.</li><li><strong>Separate lab and theory:</strong> Always track lab sessions separately if your department records them on a separate sheet.</li><li><strong>Keep medical documentation:</strong> Submit approved leave requests promptly to your department coordinator rather than waiting until finals week.</li></ul>
<p>Inside Campus Copilot, the <strong>Attendance</strong> tracker automatically calculates your live percentage and alerts you before any course drops under 75%.</p>',
            ],
            [
                'slug' => 'mul-cms-portal-submission-checklist',
                'title' => 'Safe Assignment Submission Checklist for cms.mul.edu.pk',
                'category' => 'CMS Guide',
                'excerpt' => 'A practical step-by-step checklist for preparing, naming, verifying, and uploading assignments on the official Minhaj University Lahore CMS portal without last-minute mistakes.',
                'read_minutes' => 3,
                'content_html' => '<p>Uploading an assignment minutes before the deadline is one of the most common sources of lost marks. Because <strong>cms.mul.edu.pk</strong> is the official university portal, you should always upload your work directly yourself—never share your CMS password with any third-party tool.</p>
<h2>Before You Click Submit</h2>
<ol><li><strong>Verify the file format:</strong> Confirm whether your instructor asked for PDF, DOCX, or a ZIP archive.</li><li><strong>Use a clear filename:</strong> Include your roll number and course code, e.g., <code>Roll101_CS101_Assignment1.pdf</code>.</li><li><strong>Check the cover page:</strong> Confirm your full name, roll number, program/section, course title, and instructor name are accurate.</li><li><strong>Confirm the upload receipt:</strong> After uploading on <code>cms.mul.edu.pk</code>, refresh the assignment page and verify the file size and timestamp appear.</li></ol>
<p>Use Campus Copilot\'s <strong>CMS Hub</strong> to keep a personal submission log of dates and marks alongside your official CMS uploads.</p>',
            ],
            [
                'slug' => 'active-recall-and-spaced-repetition-for-cs-exams',
                'title' => 'Active Recall & Spaced Repetition for Computer Science Midterms and Finals',
                'category' => 'Study Techniques',
                'excerpt' => 'Replace passive slide re-reading with proven active recall, past-paper pattern mapping, and 3-day spaced review blocks tailored for BSCS and engineering courses.',
                'read_minutes' => 5,
                'content_html' => '<p>Re-reading lecture slides highlights familiarity, not mastery. In technical courses like Database Systems, Computer Networks, and Web Technologies, exams test problem solving under time pressure.</p>
<h2>The 3-Step Exam Prep Loop</h2>
<ul><li><strong>Step 1 — Close-book recall:</strong> After each lecture, write 3–5 core questions on a blank sheet (e.g., "Normalize this relation to 3NF" or "Trace a TCP 3-way handshake") and answer them without looking at notes.</li><li><strong>Step 2 — Past-paper clustering:</strong> Group past exam questions by topic to identify high-frequency concepts and recurring numericals.</li><li><strong>Step 3 — Spaced review (Day 1, Day 3, Day 7):</strong> Short 25-minute review blocks spaced across a week outperform a single 6-hour cram session the night before an exam.</li></ul>
<p>Try Campus Copilot\'s <strong>Date-Sheet Study Planner</strong> and <strong>Notes Explainer + Quiz</strong> tools to turn your weekly notes into quick practice questions.</p>',
            ],
            [
                'slug' => 'choosing-a-strong-final-year-project-fyp-topic',
                'title' => 'How to Choose a Final Year Project (FYP) Topic That Stands Out in Viva',
                'category' => 'Final Year Project',
                'excerpt' => 'A practical framework for selecting a realistic, defensible FYP scope with measurable impact, clean architecture, and a live working demo for university panels.',
                'read_minutes' => 5,
                'content_html' => '<p>The best Final Year Projects solve a real problem that examiners can immediately understand and test live during the viva. Overly vague ideas often stall during implementation, while simple CRUD clones rarely earn top marks.</p>
<h2>4 Criteria for a High-Scoring FYP</h2>
<ol><li><strong>Real target users:</strong> Build for a specific group (such as university students, local clinics, or logistics teams) so every feature has a clear purpose.</li><li><strong>Clear technical depth:</strong> Combine core software engineering (authentication, database design, security) with one strong differentiator such as automation pipelines, real-time notifications, or tool-calling AI.</li><li><strong>Honest scope &amp; constraints:</strong> Document what your system integrates directly versus what remains manual for security or policy reasons—viva panels reward engineering honesty.</li><li><strong>Live deployment &amp; test script:</strong> Deploy your project on a live HTTPS URL and rehearse a crisp 2-minute end-to-end demo.</li></ol>',
            ],
            [
                'slug' => 'preparing-university-scholarship-applications',
                'title' => 'How to Prepare a Strong University Scholarship & Financial Aid Application',
                'category' => 'Scholarships & Finance',
                'excerpt' => 'Organize your academic transcripts, CGPA targets, income documents, and deadline reminders early so you never miss merit or need-based scholarship windows.',
                'read_minutes' => 4,
                'content_html' => '<p>Whether applying for merit-based tuition waivers, need-based aid, or external HEC/provincial scholarships, most missed opportunities happen because of incomplete paperwork or missed submission dates.</p>
<h2>Document Checklist to Keep Ready</h2>
<ul><li>Updated unofficial transcript and current semester CGPA calculation</li><li>Student ID card copy and CNIC / B-Form copies</li><li>Fee challan records and official fee schedule (always verify exact amounts on the university portal/accounts office)</li><li>Income verification documents (for need-based applications)</li></ul>
<p>Always verify official eligibility criteria and deadlines directly with the university Financial Aid Office—never rely on unverified social media posts.</p>',
            ],
            [
                'slug' => 'weekly-time-management-system-for-university-students',
                'title' => 'A 15-Minute Weekly Time Management System for University Semesters',
                'category' => 'Productivity',
                'excerpt' => 'Stop juggling WhatsApp class groups and sticky notes. Use a simple Sunday 15-minute reset to map lectures, assignment deadlines, and study blocks for the whole week.',
                'read_minutes' => 4,
                'content_html' => '<p>Most semester stress comes from surprises: forgetting a quiz, noticing an assignment 2 hours before midnight, or realizing a fee challan is due tomorrow.</p>
<h2>The Sunday 15-Minute Reset</h2>
<ol><li><strong>Review your section timetable (3 min):</strong> Check room changes, lab slots, and morning classes for the week ahead.</li><li><strong>List all deadlines within 7 days (5 min):</strong> Rank assignments and quizzes by due date and weightage.</li><li><strong>Block two focus sessions (5 min):</strong> Schedule two 45-minute distraction-free blocks on your lightest weekday to finish drafts 48 hours early.</li><li><strong>Verify notifications (2 min):</strong> Make sure your email, WhatsApp, or push reminders are enabled so the system taps you on the shoulder before every lecture and deadline.</li></ol>',
            ],
        ];
        $insA = $pdo->prepare("INSERT IGNORE INTO articles (slug, title, category, excerpt, content_html, read_minutes, is_published) VALUES (?, ?, ?, ?, ?, ?, 1)");
        foreach ($seedArticles as $a) {
            $insA->execute([$a['slug'], $a['title'], $a['category'], $a['excerpt'], $a['content_html'], $a['read_minutes']]);
        }
        $applied[] = 'seeded_articles';
    }

    return $applied;
}
