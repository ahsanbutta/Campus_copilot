<?php
// ============================================================
// Campus Copilot — rooms.php (Student Tool)
// Free-Room Finder (SAMPLE room & schedule data).
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Free-Room Finder';
$active = 'rooms';
require_once __DIR__ . '/includes/header.php';

$dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];
$day = isset($_GET['day']) ? (int) $_GET['day'] : min(6, (int) date('N'));
$time = isset($_GET['time']) && $_GET['time'] !== '' ? $_GET['time'] : date('H:i');
$timeSec = strlen($time) === 5 ? $time . ':00' : $time;

$rooms = [];
$busyRooms = [];
$dbError = '';

try {
    $pdo = db();
    $rooms = $pdo->query("SELECT * FROM rooms ORDER BY room_name ASC")->fetchAll();
    $st = $pdo->prepare(
        "SELECT DISTINCT room FROM timetable
         WHERE day_of_week = ? AND start_time <= ? AND end_time > ? AND room IS NOT NULL"
    );
    $st->execute([$day, $timeSec, $timeSec]);
    foreach ($st->fetchAll() as $b) {
        $busyRooms[$b['room']] = true;
    }
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Campus</span>
            <h1 class="page-title">Free-Room Finder</h1>
            <p class="subtitle">Check classroom availability for any day and time slot.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <div class="alert warn">
        <strong>SAMPLE Data Notice:</strong> Room names, capacities, and base occupancy slots are sample demonstration data.
    </div>

    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="card">
        <form method="get" class="form">
            <div class="form-grid">
                <label>Day
                    <select name="day">
                        <?php foreach ($dayNames as $num => $lbl): ?>
                            <option value="<?php echo $num; ?>" <?php echo $day === $num ? 'selected' : ''; ?>><?php echo h($lbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Time
                    <input type="time" name="time" value="<?php echo h(substr($time, 0, 5)); ?>" required>
                </label>
            </div>
            <button type="submit" class="btn small">Check Availability</button>
        </form>
    </section>

    <section class="card">
        <h2>Room Status for <?php echo h($dayNames[$day] ?? 'Selected Day'); ?> at <?php echo h(substr($time, 0, 5)); ?></h2>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th scope="col">Room</th><th scope="col">Capacity</th><th scope="col">Status</th></tr></thead>
                <tbody>
                <?php foreach ($rooms as $r):
                    $occupied = isset($busyRooms[$r['room_name']]);
                ?>
                    <tr>
                        <td><strong><?php echo h($r['room_name']); ?></strong> <?php if ($r['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?></td>
                        <td><?php echo (int) $r['capacity']; ?> seats</td>
                        <td>
                            <?php if ($occupied): ?>
                                <span class="badge danger">Occupied</span>
                            <?php else: ?>
                                <span class="badge ok">Available</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
