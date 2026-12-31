<?php
// ============================================================
// Campus Copilot — robots.php (Dynamic /robots.txt)
// Generates absolute Sitemap URL from APP_URL / live host.
// ============================================================
require_once __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$base = rtrim(site_base_url(), '/');

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Allow: /features\n";
echo "Allow: /about\n";
echo "Allow: /faq\n";
echo "Allow: /contact\n";
echo "Allow: /articles\n";
echo "Disallow: /admin\n";
echo "Disallow: /admin/\n";
echo "Disallow: /admin.php\n";
echo "Disallow: /api/\n";
echo "Disallow: /cron/\n";
echo "Disallow: /includes/\n";
echo "Disallow: /scheduler\n";
echo "Disallow: /db-init\n";
echo "Disallow: /db-migrate\n";
echo "Disallow: /login.php\n";
echo "Disallow: /register.php\n";
echo "Disallow: /logout.php\n";
echo "Disallow: /forgot_password.php\n";
echo "Disallow: /reset_password.php\n";
echo "Disallow: /verify_email.php\n";
echo "Disallow: /dashboard.php\n";
echo "Disallow: /chat.php\n";
echo "Disallow: /assignment_helper.php\n";
echo "Disallow: /timetable.php\n";
echo "Disallow: /attendance.php\n";
echo "Disallow: /assignments.php\n";
echo "Disallow: /import.php\n";
echo "Disallow: /email_import.php\n";
echo "Disallow: /notifications.php\n";
echo "Disallow: /automation.php\n";
echo "Disallow: /cms.php\n";
echo "Disallow: /courses.php\n";
echo "Disallow: /resources.php\n";
echo "Disallow: /portal.php\n";
echo "Disallow: /profile.php\n";
echo "Disallow: /tools.php\n";
echo "Disallow: /export_calendar.php\n";
echo "\nSitemap: {$base}/sitemap.xml\n";
