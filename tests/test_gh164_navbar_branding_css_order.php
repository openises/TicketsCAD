<?php
/**
 * GH#164 — agency navbar logo FOUC: branding.css must precede the brand <img>.
 *
 * Agency logos emit their stored native width/height attributes (often hundreds
 * of px). .branding-size-navbar (max-height: 36px) lives in branding.css. When
 * that stylesheet was linked near the bottom of inc/navbar.php — after the
 * brand mark markup — the browser painted the image at full size for a frame
 * then snapped it down once the sheet arrived. This test pins source order so
 * that regression cannot return silently. (Applies Beehtrix's PR #165.)
 *
 * Not @requires-db / @requires-http: it parses static source only.
 *
 * Usage: php tests/test_gh164_navbar_branding_css_order.php
 */
$pass = 0; $fail = 0;
function t($label, $cond) {
    global $pass, $fail;
    echo ($cond ? "[PASS] " : "[FAIL] ") . $label . "\n";
    $cond ? $pass++ : $fail++;
}

echo "=== GH#164 - navbar branding.css before brand mark ===\n\n";

$base = dirname(__DIR__);
$navSrc = (string) file_get_contents($base . '/inc/navbar.php');

$linkRe = '/<link\s+rel="stylesheet"\s+href="assets\/css\/branding\.css[^"]*"/';
preg_match_all($linkRe, $navSrc, $linkMatches, PREG_OFFSET_CAPTURE);
$linkCount = count($linkMatches[0]);
$cssPos = $linkCount > 0 ? (int) $linkMatches[0][0][1] : false;
$markPos = strpos($navSrc, 'branding_navbar_brand_html()');

t('inc/navbar.php links assets/css/branding.css', $cssPos !== false);
t('inc/navbar.php still calls branding_navbar_brand_html() for the brand mark', $markPos !== false);
t('branding.css is linked BEFORE branding_navbar_brand_html() (GH#164 FOUC)',
    $cssPos !== false && $markPos !== false && $cssPos < $markPos);
t('inc/navbar.php emits exactly one branding.css <link> (moved, not duplicated)', $linkCount === 1);
t('print-letterhead.js is still linked (letterhead behaviour unchanged)',
    strpos($navSrc, 'assets/js/print-letterhead.js') !== false);
t('print-letterhead.js stays AFTER the brand mark (layout FOUC is CSS-only)',
    $markPos !== false
    && strpos($navSrc, 'assets/js/print-letterhead.js') !== false
    && strpos($navSrc, 'assets/js/print-letterhead.js') > $markPos);

echo "\n=== $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
