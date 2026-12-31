<?php
// ============================================================
// Campus Copilot — dashboard.php (Phase 1 Upgraded LMS Workspace)
// Animated KPI cards, Today's Lectures, Pending Assignments with
// Countdowns, Attendance % with 75% warnings, Fee Due Date,
// SVG Charts (Dark/Light aware), and Recent Alerts.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();
$user = current_user();

$layout = 'app';
$pageTitle = 'Dashboard';
$active = 'dashboard';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/notifications.php';

$dbError = '';
$unreadCount = 0;
$hasTimetable = false;
$todayRows = [];
$nowLecture = null;
$nextLecture = null;
$nextMins = null;

$pendingCount = 0;
$submittedCount = 0;
$gradedCount = 0;
$overdueCount = 0;
$upcomingAsgs = [];

$fee = null;
$feeDaysLeft = null;

$attPct = null;
$attAttended = 0;
$attTotal = 0;
$subjectAtt = [];
$recentAlerts = [];
$today = date('Y-m-d');
$nowTime = date('H:i:s');

try {
    $pdo = db();

    generateLectureReminders($pdo, $uid);
    generateAssignmentAlerts($pdo, $uid);
    generateFeeAlerts($pdo, $uid);
    $unreadCount = unreadNotificationCount($pdo, $uid);

    // 1. Today's lectures (ONLY this student's personal + section timetable)
    require_once __DIR__ . '/includes/sections.php';
    $allMergedTT = get_merged_timetable($pdo, $uid);
    $hasTimetable = count($allMergedTT) > 0;

    $todayNum = (int) date('N');
    if ($hasTimetable && $todayNum !== 7) {
        $todayRows = array_values(array_filter($allMergedTT, fn($r) => (int) $r['day_of_week'] === $todayNum));
        foreach ($todayRows as $lec) {
            if ($lec['start_time'] <= $nowTime && $nowTime < $lec['end_time']) {
                $nowLecture = $lec;
            } elseif ($lec['start_time'] > $nowTime && $nextLecture === null) {
                $nextLecture = $lec;
                $nextMins = (int) round((strtotime($today . ' ' . $lec['start_time']) - time()) / 60);
            }
        }
    }

    // 2. Assignment counts + top 4 pending with countdowns (ONLY this student's personal + section assignments)
    $asgCntStmt = $pdo->prepare("SELECT status, COUNT(*) AS n FROM assignments WHERE user_id = ? GROUP BY status");
    $asgCntStmt->execute([$uid]);
    foreach ($asgCntStmt->fetchAll() as $r) {
        if ($r['status'] === 'pending') $pendingCount = (int) $r['n'];
        if ($r['status'] === 'submitted') $submittedCount = (int) $r['n'];
        if ($r['status'] === 'graded') $gradedCount = (int) $r['n'];
    }
    $secAsgs = get_section_assignments_for_user($pdo, $uid);
    foreach ($secAsgs as $sa) {
        if (($sa['student_status'] ?? 'pending') === 'uploaded') {
            $submittedCount++;
        } else {
            $pendingCount++;
            if (!empty($sa['due_date']) && $sa['due_date'] < $today) $overdueCount++;
        }
    }
    $odStmt = $pdo->prepare("SELECT COUNT(*) FROM assignments WHERE user_id = ? AND status = 'pending' AND due_date IS NOT NULL AND due_date < ?");
    $odStmt->execute([$uid, $today]);
    $overdueCount += (int) $odStmt->fetchColumn();

    $upStmt = $pdo->prepare(
        "SELECT a.id, a.title, a.due_date, a.is_sample, c.code
         FROM assignments a LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.user_id = ? AND a.status = 'pending'
         ORDER BY a.due_date IS NULL, a.due_date ASC LIMIT 4"
    );
    $upStmt->execute([$uid]);
    $upcomingAsgs = $upStmt->fetchAll();

    // 3. Fee due date (ONLY this student's personal fee record)
    $feeStmt = $pdo->prepare("SELECT * FROM fees WHERE user_id = ? ORDER BY due_date ASC LIMIT 1");
    $feeStmt->execute([$uid]);
    $fee = $feeStmt->fetch() ?: null;
    if ($fee && !empty($fee['due_date'])) {
        $feeDaysLeft = (int) round((strtotime($fee['due_date']) - strtotime($today)) / 86400);
    }

    // 4. Attendance per subject + overall (ONLY this student)
    $subStmt = $pdo->prepare(
        "SELECT a.attended, a.total, c.code FROM attendance a
         LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.user_id = ? AND a.total > 0
         ORDER BY c.code ASC"
    );
    $subStmt->execute([$uid]);
    $subjectAtt = $subStmt->fetchAll();
    foreach ($subjectAtt as $sa) {
        $attAttended += (int) $sa['attended'];
        $attTotal += (int) $sa['total'];
    }
    if ($attTotal > 0) {
        $attPct = round(($attAttended / $attTotal) * 100, 1);
    }

    // 5. Recent 4 alerts (strictly this student only)
    $raStmt = $pdo->prepare(
        "SELECT id, type, title, is_read, created_at, link FROM notifications
         WHERE user_id = ?
         ORDER BY is_read ASC, created_at DESC LIMIT 4"
    );
    $raStmt->execute([$uid]);
    $recentAlerts = $raStmt->fetchAll();
    $latestAnnouncement = $pdo->query("SELECT title, body, created_at FROM announcements ORDER BY created_at DESC LIMIT 1")->fetch();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

$totalAsg = $pendingCount + $submittedCount + $gradedCount;
$circumference = 2 * M_PI * 46;
$segGraded = $totalAsg > 0 ? ($gradedCount / $totalAsg) * $circumference : 0;
$segSubmitted = $totalAsg > 0 ? ($submittedCount / $totalAsg) * $circumference : 0;
$segPending = $totalAsg > 0 ? ($pendingCount / $totalAsg) * $circumference : 0;
$completionPct = $totalAsg > 0 ? round((($submittedCount + $gradedCount) / $totalAsg) * 100) : 0;
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Student Workspace · <?php echo h(date('l, d M Y')); ?></span>
            <h1 class="page-title">Welcome back, <?php echo h($user['name']); ?></h1>
            <p class="subtitle">Roll No <?php echo h($user['roll_no']); ?> · <?php echo h($user['email']); ?></p>
        </div>
        <div class="page-actions">
            <a href="export_calendar.php?scope=all" class="btn secondary small">Export Calendar (.ics)</a>
            <a href="timetable.php" class="btn secondary small">Timetable</a>
            <a href="chat.php" class="btn small">Open AI Chat</a>
        </div>
    </div>

    <?php if (!empty($latestAnnouncement)): ?>
        <div class="alert info-bar">
            <span><strong>Announcement:</strong> <?php echo h($latestAnnouncement['title']); ?> — <?php echo h($latestAnnouncement['body']); ?></span>
            <small class="hint"><?php echo h(date('d M Y', strtotime($latestAnnouncement['created_at']))); ?></small>
        </div>
    <?php endif; ?>

    <?php if ($dbError): ?>
        <div class="alert error">Database error: <?php echo h($dbError); ?></div>
    <?php else: ?>

    <?php if (!$hasTimetable && $pendingCount === 0 && $attTotal === 0): ?>
    <section class="card confirm-card" aria-label="Getting Started Checklist">
        <span class="eyebrow">Welcome to Your Private Workspace</span>
        <h2>Quick Setup Checklist</h2>
        <p class="subtitle">Your account starts completely clean—no other student's data appears here. Complete these steps to activate automatic reminders:</p>
        <ul class="onboarding-list">
            <li>
                <span><strong>1. Add or Import Your Timetable</strong> (CSV, ICS, PDF, or manual slots)</span>
                <a href="import.php" class="btn small">Smart Import &rarr;</a>
            </li>
            <li>
                <span><strong>2. Set Your Personal Fee Due Date</strong> (so 7d / 3d / 1d reminders work)</span>
                <a href="resources.php" class="btn secondary small">Fees &amp; Resources &rarr;</a>
            </li>
            <li>
                <span><strong>3. Configure Email, WhatsApp &amp; Quiet Hours</strong></span>
                <a href="profile.php" class="btn ghost small">Notification Settings &rarr;</a>
            </li>
        </ul>
    </section>
    <?php endif; ?>

    <!-- KPI Summary Cards (with reduced-motion-safe animated counters) -->
    <section class="kpi-grid" aria-label="Key Performance Indicators">
        <article class="card kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Today's Lectures</span>
                <span class="kpi-icon"><?php echo svg_icon('calendar'); ?></span>
            </div>
            <div class="kpi-value" data-count-to="<?php echo count($todayRows); ?>"><?php echo count($todayRows); ?></div>
            <p class="kpi-meta">
                <?php if (!$hasTimetable): ?>
                    Your timetable is empty. Add your classes to enable reminders.
                <?php elseif (count($todayRows) === 0): ?>
                    No classes scheduled for today.
                <?php else: ?>
                    Scheduled for <?php echo h(date('l')); ?> in your private timetable.
                <?php endif; ?>
            </p>
            <a class="kpi-link" href="timetable.php"><?php echo $hasTimetable ? 'Open Timetable' : 'Add Your Timetable'; ?> &rarr;</a>
        </article>

        <article class="card kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Pending Assignments</span>
                <span class="kpi-icon <?php echo $overdueCount > 0 ? 'danger' : ($pendingCount > 0 ? 'warn' : 'ok'); ?>"><?php echo svg_icon('file'); ?></span>
            </div>
            <div class="kpi-value" data-count-to="<?php echo (int) $pendingCount; ?>"><?php echo (int) $pendingCount; ?></div>
            <p class="kpi-meta">
                <?php if ($overdueCount > 0): ?>
                    <span class="badge danger"><?php echo (int) $overdueCount; ?> Overdue</span>
                <?php elseif ($pendingCount > 0): ?>
                    <span class="badge warn">In Progress</span>
                <?php else: ?>
                    <span class="badge ok">All Submitted</span>
                <?php endif; ?>
                Permission-gated draft &amp; CMS tracking
            </p>
            <a class="kpi-link" href="assignments.php">Manage Assignments &rarr;</a>
        </article>

        <article class="card kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Attendance Standing</span>
                <span class="kpi-icon <?php echo ($attPct !== null && $attPct < 75) ? 'danger' : 'ok'; ?>"><?php echo svg_icon('check'); ?></span>
            </div>
            <?php if ($attPct !== null): ?>
                <div class="kpi-value" data-count-to="<?php echo h($attPct); ?>" data-count-decimals="1" data-count-suffix="%"><?php echo h($attPct); ?>%</div>
                <p class="kpi-meta">
                    <span class="badge <?php echo $attPct < 75 ? 'danger' : 'ok'; ?>">
                        <?php echo $attPct < 75 ? 'Below 75% Warning' : 'Meets 75% Policy'; ?>
                    </span>
                    <?php echo (int) $attAttended; ?> / <?php echo (int) $attTotal; ?> lectures
                </p>
            <?php else: ?>
                <div class="kpi-value muted-val">No Records</div>
                <p class="kpi-meta">Mark Present or Absent per lecture to track your 75% standing.</p>
            <?php endif; ?>
            <a class="kpi-link" href="attendance.php">Open Attendance &rarr;</a>
        </article>

        <article class="card kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Fee Challan Due</span>
                <span class="kpi-icon warn"><?php echo svg_icon('wallet'); ?></span>
            </div>
            <div class="kpi-value"><?php echo $fee ? h(date('d M Y', strtotime($fee['due_date']))) : '—'; ?></div>
            <p class="kpi-meta">
                <?php if ($feeDaysLeft !== null): ?>
                    <span class="badge <?php echo $feeDaysLeft <= 7 ? 'warn' : 'neutral'; ?>">
                        <?php echo $feeDaysLeft >= 0 ? $feeDaysLeft . ' day(s) left' : abs($feeDaysLeft) . ' day(s) overdue'; ?>
                    </span>
                <?php endif; ?>
                Verify exact amount on cms.mul.edu.pk
            </p>
            <a class="kpi-link" href="resources.php">Fees &amp; Resources &rarr;</a>
        </article>
    </section>

    <!-- Today's Lectures + Pending Assignments with Countdowns + Recent Alerts -->
    <section class="grid-3 reveal" aria-label="Daily Action Panels">
        <article class="card">
            <div class="chart-header">
                <h2>Today's Lectures</h2>
                <a href="timetable.php" class="hint">Full week &rarr;</a>
            </div>
            <?php if (!$hasTimetable): ?>
                <p class="subtitle">Your personal timetable is empty. Add your weekly classes to enable 10-minute alerts.</p>
                <div class="btn-row"><a href="timetable.php" class="btn secondary small">Add Timetable</a></div>
            <?php elseif (!$todayRows): ?>
                <p class="subtitle">No lectures scheduled for today (<?php echo h(date('l')); ?>).</p>
            <?php else: ?>
                <ul class="list">
                    <?php foreach (array_slice($todayRows, 0, 4) as $lec):
                        $isNow = ($lec['start_time'] <= $nowTime && $nowTime < $lec['end_time']);
                        $isDone = ($lec['end_time'] <= $nowTime);
                    ?>
                    <li>
                        <strong><?php echo h($lec['code'] ?: 'Class'); ?></strong>
                        <span class="badge <?php echo $isNow ? 'ok' : ($isDone ? 'neutral' : 'warn'); ?>">
                            <?php echo $isNow ? 'In Progress' : ($isDone ? 'Done' : 'Upcoming'); ?>
                        </span>
                        <div class="hint tabular"><?php echo h(substr($lec['start_time'], 0, 5)); ?>–<?php echo h(substr($lec['end_time'], 0, 5)); ?> · Room <?php echo h($lec['room']); ?></div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>

        <article class="card">
            <div class="chart-header">
                <h2>Pending Deadlines</h2>
                <a href="assignments.php" class="hint">All &rarr;</a>
            </div>
            <?php if (!$upcomingAsgs): ?>
                <p class="subtitle">All assignments are submitted or graded.</p>
            <?php else: ?>
                <ul class="list">
                    <?php foreach ($upcomingAsgs as $a):
                        $badgeTxt = 'No due date';
                        $badgeCls = 'neutral';
                        if ($a['due_date']) {
                            $d = (int) round((strtotime($a['due_date']) - strtotime($today)) / 86400);
                            if ($d < 0) { $badgeTxt = abs($d) . 'd overdue'; $badgeCls = 'danger'; }
                            elseif ($d === 0) { $badgeTxt = 'Due today'; $badgeCls = 'danger'; }
                            else { $badgeTxt = $d . 'd left'; $badgeCls = $d <= 3 ? 'warn' : 'neutral'; }
                        }
                    ?>
                    <li>
                        <strong><?php echo h($a['code'] ?: 'Course'); ?></strong> — <?php echo h($a['title']); ?>
                        <?php if ($a['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?>
                        <div><span class="badge <?php echo $badgeCls; ?>"><?php echo h($badgeTxt); ?></span></div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>

        <article class="card">
            <div class="chart-header">
                <h2>Recent Alerts</h2>
                <a href="notifications.php" class="hint">Inbox (<?php echo (int) $unreadCount; ?>) &rarr;</a>
            </div>
            <?php if (!$recentAlerts): ?>
                <p class="subtitle">No recent alerts in your inbox.</p>
            <?php else: ?>
                <ul class="list">
                    <?php foreach ($recentAlerts as $al): ?>
                    <li>
                        <span class="badge <?php echo !$al['is_read'] ? 'warn' : 'neutral'; ?>"><?php echo h(ucfirst($al['type'])); ?></span>
                        <strong><?php echo h($al['title']); ?></strong>
                        <div class="hint tabular"><?php echo h(date('d M, H:i', strtotime($al['created_at']))); ?></div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>
    </section>

    <!-- Visual Charts: Attendance & Assignment Progress -->
    <section class="chart-grid reveal" aria-label="Academic Progress Charts">
        <article class="card chart-card">
            <div class="chart-header">
                <h2>Attendance by Subject</h2>
                <a href="attendance.php" class="hint">Details &rarr;</a>
            </div>
            <?php if ($subjectAtt): ?>
                <div class="bar-chart">
                    <?php foreach (array_slice($subjectAtt, 0, 5) as $sa):
                        $pct = round(($sa['attended'] / $sa['total']) * 100, 1);
                        $cls = $pct < 75 ? 'danger' : ($pct < 80 ? 'warn' : 'ok');
                    ?>
                    <div>
                        <div class="bar-row-head">
                            <strong><?php echo h($sa['code'] ?? 'Course'); ?></strong>
                            <span><?php echo h($pct); ?>% (<?php echo (int) $sa['attended']; ?>/<?php echo (int) $sa['total']; ?>)</span>
                        </div>
                        <div class="bar-track" role="progressbar" aria-valuenow="<?php echo (int) round($pct); ?>" aria-valuemin="0" aria-valuemax="100">
                            <svg width="100%" height="10" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">
                                <rect x="0" y="0" width="<?php echo (float) min(100, max(0, $pct)); ?>" height="10" rx="5" fill="<?php echo $cls === 'danger' ? '#dc2626' : ($cls === 'warn' ? '#d97706' : '#059669'); ?>"></rect>
                            </svg>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="subtitle">No per-subject attendance data recorded yet. Mark your first lecture on the <a href="attendance.php">Attendance</a> page.</p>
            <?php endif; ?>
        </article>

        <article class="card chart-card">
            <div class="chart-header">
                <h2>Assignment Progress</h2>
                <a href="assignments.php" class="hint">Manage &rarr;</a>
            </div>
            <div class="donut-wrap">
                <svg class="donut-svg" viewBox="0 0 120 120" role="img" aria-label="Assignment progress: <?php echo (int) $completionPct; ?> percent completed">
                    <circle class="donut-track" cx="60" cy="60" r="46" fill="none" stroke-width="14"></circle>
                    <?php if ($totalAsg > 0): ?>
                        <circle cx="60" cy="60" r="46" fill="none" stroke="#059669" stroke-width="14"
                            stroke-dasharray="<?php echo round($segGraded, 2); ?> <?php echo round($circumference, 2); ?>"
                            transform="rotate(-90 60 60)"></circle>
                        <circle cx="60" cy="60" r="46" fill="none" stroke="#2563eb" stroke-width="14"
                            stroke-dasharray="<?php echo round($segSubmitted, 2); ?> <?php echo round($circumference, 2); ?>"
                            stroke-dashoffset="-<?php echo round($segGraded, 2); ?>"
                            transform="rotate(-90 60 60)"></circle>
                        <circle cx="60" cy="60" r="46" fill="none" stroke="#d97706" stroke-width="14"
                            stroke-dasharray="<?php echo round($segPending, 2); ?> <?php echo round($circumference, 2); ?>"
                            stroke-dashoffset="-<?php echo round($segGraded + $segSubmitted, 2); ?>"
                            transform="rotate(-90 60 60)"></circle>
                    <?php endif; ?>
                    <text class="donut-text-main" x="60" y="57" text-anchor="middle" font-size="20" font-weight="700"><?php echo (int) $completionPct; ?>%</text>
                    <text class="donut-text-sub" x="60" y="73" text-anchor="middle" font-size="10.5">Completed</text>
                </svg>
                <ul class="donut-legend">
                    <li><span class="legend-dot graded"></span> Graded: <strong><?php echo (int) $gradedCount; ?></strong></li>
                    <li><span class="legend-dot submitted"></span> Submitted: <strong><?php echo (int) $submittedCount; ?></strong></li>
                    <li><span class="legend-dot pending"></span> Pending: <strong><?php echo (int) $pendingCount; ?></strong></li>
                </ul>
            </div>
        </article>
    </section>

    <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
