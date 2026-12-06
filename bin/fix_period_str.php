<?php
/**
 * Backfill the period qualifier strings on pmetadata:
 *
 *   pmeta_startyr_str / pmeta_endyr_str
 *
 * The item page renders only the *_str columns ("1xx", "50~", "open"),
 * while the numeric columns hold the canonical boundary year. Rows written
 * before this split have a number but an empty string — they display as
 * "not yet provided" although a year exists (the edit form falls back to
 * the number, which is why the value reappears there and on save).
 *
 * This script fills the missing strings with the plain year, which
 * round-trips through SiteFormData's parser unchanged ('71' → 71,
 * '-300' → -300). The sentinel 9999 on the end side maps to 'open'.
 * It also clears '0' strings — year zero does not exist (the '0x'
 * notations, which resolve to real years, are left alone).
 *
 * Safe to re-run: only touches rows whose string column is still empty,
 * or '0' strings paired with a zero year.
 *
 * Run:      docker exec vici-novo-php php bin/fix_period_str.php
 * Dry run:  docker exec vici-novo-php php bin/fix_period_str.php --dry-run
 */

require __DIR__ . '/../vendor/autoload.php';

spl_autoload_register(function ($class) {
    $prefix = 'Vici\\';
    if (strncmp($class, $prefix, 5) === 0) {
        $file = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, 5)) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    }
});

$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        putenv(trim($k) . '=' . trim($v));
        $_ENV[trim($k)] = trim($v);
    }
}

$dryRun = in_array('--dry-run', $argv, true);
$db = new Vici\DB\DBConnector();

$emptyStart = "(pmeta_startyr_str IS NULL OR pmeta_startyr_str = '')";
$emptyEnd   = "(pmeta_endyr_str   IS NULL OR pmeta_endyr_str   = '')";

$startCount = (int)$db->query(
    "SELECT COUNT(*) FROM pmetadata
     WHERE pmeta_startyr IS NOT NULL AND pmeta_startyr <> 0 AND $emptyStart"
)->fetchColumn();
$endCount = (int)$db->query(
    "SELECT COUNT(*) FROM pmetadata
     WHERE pmeta_endyr IS NOT NULL AND pmeta_endyr <> 0 AND $emptyEnd"
)->fetchColumn();
$endOpen  = (int)$db->query(
    "SELECT COUNT(*) FROM pmetadata
     WHERE pmeta_endyr = 9999 AND $emptyEnd"
)->fetchColumn();

$zeroStart = (int)$db->query(
    "SELECT COUNT(*) FROM pmetadata
     WHERE pmeta_startyr_str = '0' AND pmeta_startyr = 0"
)->fetchColumn();
$zeroEnd   = (int)$db->query(
    "SELECT COUNT(*) FROM pmetadata
     WHERE pmeta_endyr_str = '0' AND pmeta_endyr = 0"
)->fetchColumn();

$startSql = "UPDATE pmetadata SET pmeta_startyr_str = CAST(pmeta_startyr AS CHAR)
             WHERE pmeta_startyr IS NOT NULL AND pmeta_startyr <> 0 AND $emptyStart";
$endSql   = "UPDATE pmetadata SET pmeta_endyr_str = CASE
                 WHEN pmeta_endyr = 9999 THEN 'open'
                 ELSE CAST(pmeta_endyr AS CHAR) END
             WHERE pmeta_endyr IS NOT NULL AND pmeta_endyr <> 0 AND $emptyEnd";
$zeroStartSql = "UPDATE pmetadata SET pmeta_startyr_str = ''
                 WHERE pmeta_startyr_str = '0' AND pmeta_startyr = 0";
$zeroEndSql   = "UPDATE pmetadata SET pmeta_endyr_str = ''
                 WHERE pmeta_endyr_str = '0' AND pmeta_endyr = 0";

echo "start years to backfill     : $startCount\n";
echo "end years to backfill       : $endCount (of which 'open' 9999: $endOpen)\n";
echo "'0' strings to clear        : $zeroStart start + $zeroEnd end (year 0 does not exist)\n";

if ($startCount === 0 && $endCount === 0 && $zeroStart === 0 && $zeroEnd === 0) {
    echo "nothing to do — qualifier strings are already complete\n";
    exit;
}

if ($dryRun) {
    echo "dry run — nothing updated\n";
    echo "$startSql\n$endSql\n$zeroStartSql\n$zeroEndSql\n";
    exit;
}

echo "start years updated : ", $db->query($startSql)->rowCount(), "\n";
echo "end years updated   : ", $db->query($endSql)->rowCount(), "\n";
echo "'0' strings cleared : ", $db->query($zeroStartSql)->rowCount() + $db->query($zeroEndSql)->rowCount(), "\n";
