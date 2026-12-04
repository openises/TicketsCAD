<?php
/**
 * GH#163 (PR by bkcraft-1): USGS retired the USGSImageryTopo MapServer service
 * (gone after 2026-11-16), so its tile URL now 404s. The usgs_imagery_topo
 * provider id is KEPT (installs saved it as their tile provider) but repointed
 * to the live USGSImageryOnly service. This pins both halves: no retired
 * USGSImageryTopo tile URL remains in the shipped JS/PHP, and the
 * usgs_imagery_topo id resolves to USGSImageryOnly.
 *
 * Not @requires-db / @requires-http: static source only.
 *
 * Usage: php tests/test_usgs_imagery_topo_retired.php
 */
$pass = 0; $fail = 0;
function t($label, $cond) {
    global $pass, $fail;
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    $cond ? $pass++ : $fail++;
}

echo "=== GH#163 - retired USGSImageryTopo repointed to USGSImageryOnly ===\n\n";

$base = dirname(__DIR__);
$files = ['assets/js/app.js', 'assets/js/config.js', 'inc/tile-config.php', 'inc/tile-proxy.php'];
foreach ($files as $f) {
    $s = (string) @file_get_contents($base . '/' . $f);
    t("{$f}: no retired USGSImageryTopo tile URL remains", strpos($s, 'USGSImageryTopo') === false);
}

$cfg = (string) @file_get_contents($base . '/assets/js/config.js');
t('config.js keeps the usgs_imagery_topo id (installs saved it)', strpos($cfg, 'usgs_imagery_topo') !== false);
t('config.js usgs_imagery_topo now points at USGSImageryOnly',
    preg_match('/usgs_imagery_topo:\s*[\'"][^\'"]*USGSImageryOnly/', $cfg) === 1);

$tc = (string) @file_get_contents($base . '/inc/tile-config.php');
t('inc/tile-config.php usgs_imagery_topo -> USGSImageryOnly',
    preg_match('/usgs_imagery_topo[\'"]\s*=>\s*[\'"][^\'"]*USGSImageryOnly/', $tc) === 1);

echo "\n=== $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
