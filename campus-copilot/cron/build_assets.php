<?php
// ============================================================
// Campus Copilot — cron/build_assets.php (CLI Asset Minifier)
// Generates minified .min.css and .min.js files in /assets
// with zero external build tools required.
// ============================================================
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

$assetsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets';

function minify_css($css)
{
    $css = preg_replace('!/\*.*?\*/!s', '', $css);
    $css = preg_replace('/\s+/', ' ', $css);
    $css = preg_replace('/\s*([{}:;,>+~])\s*/', '$1', $css);
    $css = str_replace(';}', '}', $css);
    return trim($css);
}

function minify_js($js)
{
    // Strip single-line // comments (not inside http:// or https://) and block comments safely
    $js = preg_replace('/\/\*[\s\S]*?\*\//', '', $js);
    $lines = preg_split('/\r\n|\r|\n/', $js);
    $out = [];
    foreach ($lines as $line) {
        $t = trim($line);
        if ($t === '' || strpos($t, '//') === 0) continue;
        $out[] = $t;
    }
    return implode("\n", $out);
}

$cssIn = $assetsDir . DIRECTORY_SEPARATOR . 'style.css';
$cssOut = $assetsDir . DIRECTORY_SEPARATOR . 'style.min.css';
$cssMin = minify_css((string) file_get_contents($cssIn));
file_put_contents($cssOut, $cssMin);
echo "style.css (" . filesize($cssIn) . " B) -> style.min.css (" . filesize($cssOut) . " B)\n";

foreach (['theme-init', 'ui', 'layout', 'notifications', 'app'] as $name) {
    $in = $assetsDir . DIRECTORY_SEPARATOR . $name . '.js';
    $out = $assetsDir . DIRECTORY_SEPARATOR . $name . '.min.js';
    if (!is_file($in)) continue;
    $min = minify_js((string) file_get_contents($in));
    file_put_contents($out, $min);
    echo "{$name}.js (" . filesize($in) . " B) -> {$name}.min.js (" . filesize($out) . " B)\n";
}
