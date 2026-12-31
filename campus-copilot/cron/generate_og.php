<?php
// Generates a crisp 1200x630 Open Graph image (assets/og-image.png)
$im = imagecreatetruecolor(1200, 630);
$bg = imagecolorallocate($im, 11, 27, 43);
$card = imagecolorallocate($im, 18, 41, 66);
$accent = imagecolorallocate($im, 59, 130, 246);
$white = imagecolorallocate($im, 255, 255, 255);
$muted = imagecolorallocate($im, 176, 196, 222);

imagefilledrectangle($im, 0, 0, 1200, 630, $bg);
imagefilledrectangle($im, 56, 56, 1144, 574, $card);
imagefilledrectangle($im, 56, 56, 1144, 68, $accent);

imagestring($im, 5, 108, 135, 'MINHAJ UNIVERSITY LAHORE  -  INDEPENDENT STUDENT PROJECT', $accent);
imagestring($im, 5, 108, 210, 'CAMPUS COPILOT', $white);
imagestring($im, 4, 108, 272, 'Automated Student Portal, Section Timetables & AI Academic Assistant', $muted);
imagestring($im, 3, 108, 345, '10-Min Lecture Alerts   |   75% Attendance Guard   |   Assignments & CMS Hub', $white);
imagestring($im, 3, 108, 380, 'Email + WhatsApp + Web Push Automation   |   Zero CMS Passwords Stored', $muted);
imagestring($im, 3, 108, 495, 'https://campuscopilot-alpha.vercel.app', $accent);

$out = dirname(__DIR__) . '/assets/og-image.png';
imagepng($im, $out, 9);
imagedestroy($im);
echo "Generated {$out} (" . filesize($out) . " bytes)\n";
