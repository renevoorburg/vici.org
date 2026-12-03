<?php
/**
 * Drop the legacy identifier columns on pmetadata (IDENTIFIERS.md §3):
 *
 *   pmeta_extids      — the <span> blob
 *   pmeta_pleiades / pmeta_livius / pmeta_romaq / pmeta_dare /
 *   pmeta_mithraeum   — the five per-type columns
 *
 * Run AFTER the values were migrated to pnt_extid_lnk. Fragments the
 * migration could not recognize live only in the blob — after this drop
 * they are gone for good. A dry run reports row counts without touching
 * anything.
 *
 * Safety: refuses when pnt_extid_lnk is empty while the old columns still
 * hold data (the migration has not run here) — override with --force.
 *
 * Run:          docker exec vici-novo-php php bin/cleanup_extids.php
 * Dry run:      docker exec vici-novo-php php bin/cleanup_extids.php --dry-run
 * Force:        docker exec vici-novo-php php bin/cleanup_extids.php --force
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
$force  = in_array('--force', $argv, true);
$db = new Vici\DB\DBConnector();

$oldCols = ['pmeta_extids', 'pmeta_pleiades', 'pmeta_livius', 'pmeta_romaq', 'pmeta_dare', 'pmeta_mithraeum'];

/* ---------- which of the old columns still exist ---------- */

$existing = [];
foreach ($oldCols as $col) {
    $exists = $db->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pmetadata' AND COLUMN_NAME = '$col'"
    )->fetchColumn();
    if ($exists) {
        $existing[] = $col;
    }
}
if ($existing === []) {
    echo "nothing to drop — pmetadata is already clean\n";
    exit;
}

/* ---------- safety check ---------- */

$linked  = (int)$db->query("SELECT COUNT(*) FROM pnt_extid_lnk")->fetchColumn();
$withOld = (int)$db->query(
    "SELECT COUNT(*) FROM pmetadata WHERE " . implode(" > '' OR ", $existing) . " > ''"
)->fetchColumn();

echo "pnt_extid_lnk rows            : $linked\n";
echo "pmetadata rows with old data  : $withOld\n";
echo "columns to drop               : " . implode(', ', $existing) . "\n";

if ($linked === 0 && $withOld > 0 && !$force) {
    echo "REFUSING: pnt_extid_lnk is empty but the old columns still hold identifier\n";
    echo "data — the migration has not run here. Migrate first, or pass --force\n";
    echo "to drop anyway.\n";
    exit(1);
}

$alter = "ALTER TABLE pmetadata " . implode(', ', array_map(fn($c) => "DROP COLUMN $c", $existing));
echo "ALTER: $alter\n";
if ($dryRun) {
    echo "dry run — nothing dropped\n";
    exit;
}
$db->query($alter);
echo "columns dropped\n";
