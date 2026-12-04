<?php
/**
 * Regression test for GHSA-hh3c-4743-84g3 (2026-12-04).
 *
 * api/constituents-export.php streamed the ENTIRE constituents PII table as
 * CSV (names, phones, email, street/city/state/zip, GPS) behind only a
 * session check -- no RBAC gate -- while its single-record read sibling
 * api/constituents.php -> constituents_gate_read() enforces
 * rbac_can('field.caller_history'). So any authenticated low-privilege role,
 * INCLUDING ones explicitly denied the single-record read, could download the
 * whole table.
 *
 * This drives the REAL endpoint through a CLI subprocess probe
 * (tests/_constituents_export_rbac_probe.php) as:
 *   (a) a Read-Only user (role 5, which lacks field.caller_history)
 *       -> must be refused, and must receive NO constituent PII; and
 *   (b) Super Admin -> must receive the CSV (the PII the gate protects).
 *
 * Against the UNPATCHED endpoint, case (a) emits the CSV (the bug), so this
 * test fails loudly on a regression rather than passing by construction.
 *
 * NOT @requires-http: the probe is a CLI subprocess, so this runs in CI's
 * NEWUI_TEST_NO_HTTP suite like the other endpoint probes.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_test_admin.php';

$prefix = $GLOBALS['db_prefix'] ?? '';
$pass = 0; $fail = 0;
function t(string $label, bool $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "[PASS] {$label}\n"; }
    else       { $fail++; echo "[FAIL] {$label}\n"; }
}

$MARK     = 'HH3C-EXPORT-' . bin2hex(random_bytes(4));  // distinctive PII marker
$conId    = 900900901;
$denyId   = 900900902;
$denyRole = 5;                                          // Read-Only (lacks field.caller_history)

$cleanup = function () use ($prefix, $conId, $denyId) {
    try { db_query("DELETE FROM `{$prefix}constituents` WHERE `id` = ?", [$conId]); } catch (Throwable $e) {}
    try { db_query("DELETE FROM `{$prefix}user_roles` WHERE `user_id` = ?", [$denyId]); } catch (Throwable $e) {}
    try { db_query("DELETE FROM `{$prefix}user` WHERE `id` = ?", [$denyId]); } catch (Throwable $e) {}
};
$cleanup();
register_shutdown_function($cleanup);

function cexp_role_has(int $roleId, string $code): bool {
    global $prefix;
    $n = db_fetch_value(
        "SELECT COUNT(*) FROM `{$prefix}role_permissions` rp
           JOIN `{$prefix}permissions` p ON p.id = rp.permission_id
          WHERE rp.role_id = ? AND p.code = ?",
        [$roleId, $code]
    );
    return (int) $n > 0;
}

function cexp_run_probe(array $args): string {
    $out = tempnam(sys_get_temp_dir(), 'cexp_');
    $cmd = array_merge([PHP_BINARY, __DIR__ . '/_constituents_export_rbac_probe.php'], $args);
    $p = proc_open(
        $cmd,
        [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $out, 'a']],
        $pipes, null, null, ['bypass_shell' => true]
    );
    if (is_resource($p)) { fclose($pipes[0]); proc_close($p); }
    $s = (string) @file_get_contents($out);
    @unlink($out);
    return $s;
}

try {
    // The denied role must genuinely lack the permission, or the test is vacuous.
    t("Read-Only (role {$denyRole}) lacks field.caller_history", !cexp_role_has($denyRole, 'field.caller_history'));

    $adminId = test_admin_user_id();
    t('resolved a Super Admin user id', $adminId > 0);

    // A throwaway constituent carrying a distinctive PII marker.
    db_query(
        "INSERT INTO `{$prefix}constituents` (`id`, `contact`, `phone`, `updated`, `_by`)
         VALUES (?, ?, ?, NOW(), 0)",
        [$conId, $MARK, '6125550001']
    );
    // A denied user holding only the Read-Only role.
    db_query(
        "INSERT INTO `{$prefix}user` (`id`, `user`, `passwd`) VALUES (?, ?, ?)",
        [$denyId, 'hh3c-deny-' . $denyId, password_hash('unused-test-fixture', PASSWORD_BCRYPT)]
    );
    db_query("INSERT INTO `{$prefix}user_roles` (`user_id`, `role_id`) VALUES (?, ?)", [$denyId, $denyRole]);

    // (a) Denied user: refused, and crucially NO PII and NO CSV reach them.
    $denied = cexp_run_probe(['', (string) $denyId]);
    t('denied user is refused (Insufficient permissions)', strpos($denied, 'Insufficient permissions') !== false);
    t('denied user receives NO constituent PII (the marker)', strpos($denied, $MARK) === false);
    t('denied user receives NO CSV column header (Latitude)', strpos($denied, 'Latitude') === false);

    // (b) Super Admin: not blocked, and receives the CSV the gate protects.
    $ok = cexp_run_probe(['', (string) $adminId]);
    t('authorized Super Admin is NOT blocked', strpos($ok, 'Insufficient permissions') === false);
    t('authorized Super Admin receives the CSV header', strpos($ok, 'Latitude') !== false && strpos($ok, 'Phone') !== false);
    t('authorized Super Admin can see the constituent PII', strpos($ok, $MARK) !== false);

} catch (Throwable $e) {
    $fail++;
    echo '[FAIL] unexpected exception: ' . $e->getMessage() . "\n";
}

echo "\n=== {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
