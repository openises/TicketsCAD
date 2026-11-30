<?php
/**
 * test_usgs_imagery_topo_retired.php — nothing may request the retired USGS service.
 *
 * USGS retired the Imagery Topo Base Map: the USGSImageryTopo service is not
 * available after 2026-11-16 and every tile request fails. Installs may still
 * have saved `usgs_imagery_topo` as their tile provider, so that id is kept and
 * must now serve the USGSImageryOnly tiles instead of blank ones.
 *
 * https://www.usgs.gov/the-national-map-data-delivery/news/imagery-topo-base-map-retirement
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../inc/tile-proxy.php';
require_once __DIR__ . '/../inc/tile-config.php';

$base = realpath(__DIR__ . '/..');

echo "=== Retired USGS Imagery Topo service ===\n\n";
$pass = 0; $fail = 0;
function ok($name) { global $pass; echo "[PASS] $name\n"; $pass++; }
function bad($name, $why = '') { global $fail; echo "[FAIL] $name" . ($why !== '' ? " — $why" : '') . "\n"; $fail++; }
function is_true($cond, $name, $why = '') { if ($cond) { ok($name); } else { bad($name, $why); } }

$templates = tile_provider_templates();
is_true(isset($templates['usgs_imagery_topo']), 'the saved id usgs_imagery_topo is still a known provider');
is_true(strpos($templates['usgs_imagery_topo'] ?? '', 'USGSImageryTopo') === false,
    'its tile URL no longer names the retired service', $templates['usgs_imagery_topo'] ?? '');
is_true(($templates['usgs_imagery_topo'] ?? '') === ($templates['usgs_imagery'] ?? null),
    'it serves the same tiles as usgs_imagery');

$policy = tile_proxy_policy();
is_true(isset($policy['usgs_imagery_topo']), 'the tile proxy still accepts usgs_imagery_topo');
is_true(strpos($policy['usgs_imagery_topo']['url'] ?? '', 'USGSImageryTopo') === false,
    'the proxy no longer fetches from the retired service', $policy['usgs_imagery_topo']['url'] ?? '');

foreach (['assets/js/app.js', 'assets/js/config.js'] as $rel) {
    $src = (string) file_get_contents($base . '/' . $rel);
    is_true(strpos($src, 'USGSImageryTopo') === false, "$rel never requests the retired service");
}

echo "\n=== $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
