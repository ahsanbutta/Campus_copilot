<?php
// ============================================================
// Campus Copilot — admin/index.php
// Redirects /admin cleanly to admin panel (if authenticated)
// or hidden admin/login.php (never exposes setup directly).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';

if (is_admin()) {
    header('Location: ' . site_base_url('../') . '/admin.php');
    exit;
}

header('Location: ' . site_base_url('../') . '/admin/login.php');
exit;
