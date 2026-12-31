<?php
require_once __DIR__ . '/includes/auth.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    logout_student();
    header('Location: index.php');
    exit;
}
header('Location: dashboard.php');
exit;
