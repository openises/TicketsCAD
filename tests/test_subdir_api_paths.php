<?php
/**
 * Browser-facing code must not request root-absolute /api/ URLs.
 *
 * WHY THIS IS A TEST (GH#167)
 *
 *   TicketsCAD is often served from a subdirectory (https://host/ticketscad/,
 *   or the documented XAMPP layout http://host/newui/). Almost every call site
 *   already uses a relative 'api/...' path, which resolves inside the install.
 *   A few used '/api/...' instead, which ignores the install path and goes to
 *   https://host/api/... . On a server where /api belongs to another
 *   application, every TicketsCAD page (the navbar's push-key check) sent a
 *   request to that application; when it is password protected, each page
 *   load raised a 401 and a browser login prompt.
 *
 *   This scans the code that reaches the browser (tracked .js files, and the
 *   PHP pages and inc/ partials that emit HTML/JS or URLs the browser follows)
 *   for a string literal that STARTS with /api/. A literal appended to a base
 *   URL ($base . '/api/...', origin + '/api/...') is fine and is not matched:
 *   the base already carries the install path.
 *
 *   api/, sql/, tools/ and tests/ are out of scope: they run on the server and
 *   use /api/ as a path fragment to compare against, not as a URL to request.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function sap_ok(string $what, bool $cond, string $why = ''): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "[PASS] {$what}\n"; }
    else       { $fail++; echo "[FAIL] {$what}" . ($why !== '' ? " -- {$why}" : '') . "\n"; }
}

echo "=== Root-absolute /api/ URLs in browser-facing code ===\n\n";

/** Every tracked file (git), or a directory walk when git is not available. */
function sap_tracked_files(string $root): array {
    $out = [];
    $proc = @proc_open(['git', '-C', $root, 'ls-files', '-z'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (is_resource($proc)) {
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code === 0 && $stdout !== '' && $stdout !== false) {
            foreach (explode("\0", $stdout) as $f) {
                if ($f !== '') $out[] = $f;
            }
            return $out;
        }
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $fi) {
        $rel = str_replace('\\', '/', substr($fi->getPathname(), strlen($root) + 1));
        if (preg_match('#^(\.git|vendor|cache|uploads|node_modules)/#', $rel)) continue;
        if ($fi->isFile()) $out[] = $rel;
    }
    return $out;
}

/** Code the browser runs or receives URLs from. */
function sap_in_scope(string $rel): bool {
    if (preg_match('#(^|/)(vendor|node_modules|docs|specs|tests|tools|sql|api)/#', $rel)) return false;
    if (preg_match('#\.min\.js$#', $rel)) return false;
    if (preg_match('#\.js$#', $rel)) return true;
    // Top-level pages and inc/ partials.
    return (bool) preg_match('#^(inc/[^/]+|[^/]+)\.php$#', $rel);
}

$files = array_values(array_filter(sap_tracked_files($root), 'sap_in_scope'));
sap_ok('the scan covers a real tree (more than 50 browser-facing files)', count($files) > 50, count($files) . ' files');
sap_ok('the scan includes the navbar, the push client and the service worker',
       in_array('inc/navbar.php', $files, true)
       && in_array('assets/js/push-client.js', $files, true)
       && in_array('sw.js', $files, true));

// A quote that opens a literal starting with /api/, NOT preceded by a
// concatenation operator (PHP "." or JS "+"), which would mean a base URL
// is being prefixed.
$pattern = '#(^|[^.+\s])\s*([\'"`])/api/#m';
$hits = [];
foreach ($files as $rel) {
    $path = $root . '/' . $rel;
    if (!is_file($path) || filesize($path) > 8 * 1024 * 1024) continue;
    $lines = preg_split('/\R/', (string) @file_get_contents($path));
    foreach ($lines as $i => $line) {
        if (preg_match($pattern, $line)) {
            $hits[] = $rel . ':' . ($i + 1) . '  ' . trim($line);
        }
    }
}
sap_ok('no browser-facing code requests a root-absolute /api/ URL (use a relative api/ path)',
       $hits === [], "\n    " . implode("\n    ", $hits));

echo "\n=== {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
