<?php
/**
 * CLI probe for tests/test_constituents_export_rbac.php -- drives
 * api/constituents-export.php through the REAL endpoint file (which streams
 * CSV and exit()s, or json_error()s a 403 and exit()s, so one call = one
 * subprocess). Mirrors tests/_gh100_winlink_export_probe.php.
 *
 * Usage: php tests/_constituents_export_rbac_probe.php "<query-string>" [user_id]
 *
 * File name starts with `_` so tools/test_all.php (which globs test_*.php)
 * does not try to run it as a test.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }

ini_set('display_errors', '0');
error_reporting(E_ALL);

$root = dirname(__DIR__);
require_once $root . '/config.php';
require_once $root . '/tests/_test_admin.php';

$dir = sys_get_temp_dir() . '/newui_cexport_sess';
if (!is_dir($dir)) @mkdir($dir, 0777, true);
session_save_path($dir);
$sid = 'cexp' . bin2hex(random_bytes(8));
session_id($sid);
session_start();
$_SESSION['user_id']  = !empty($argv[2]) ? (int) $argv[2] : test_admin_user_id();
$_SESSION['username'] = 'cexport-probe';
session_write_close();

$_COOKIE[session_name()] = $sid;
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['REMOTE_ADDR']     = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'cexport-probe';

$qs = (string) ($argv[1] ?? '');
parse_str($qs, $_GET);

include $root . '/api/constituents-export.php';
