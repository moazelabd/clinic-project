<?php
declare(strict_types=1);
/** Admin: download a full .sql backup of the database (structure + data). */
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/audit.php';
if (!is_admin()) { header('Location: dashboard.php'); exit; }

@set_time_limit(120);
$tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
$name = 'backup-' . date('Y-m-d-His') . '.sql';

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: no-store');

echo "-- EBD clinic backup " . date('Y-m-d H:i:s') . "\n";
echo "-- Restore: phpMyAdmin > Import this file into an EMPTY database.\n";
echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n";
foreach ($tables as [$t]) {
    $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $t) . '`')->fetch(PDO::FETCH_NUM)[1];
    echo "DROP TABLE IF EXISTS `$t`;\n$create;\n\n";
    $stmt = $pdo->query('SELECT * FROM `' . str_replace('`', '', $t) . '`', PDO::FETCH_NUM);
    $batch = [];
    while ($row = $stmt->fetch()) {
        $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row);
        $batch[] = '(' . implode(',', $vals) . ')';
        if (count($batch) >= 200) { echo "INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n"; $batch = []; }
    }
    if ($batch) echo "INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n";
    echo "\n";
}
echo "SET FOREIGN_KEY_CHECKS=1;\n";

$pdo->prepare('REPLACE INTO app_settings (name, value) VALUES (\'last_backup\', :v)')->execute([':v' => date('Y-m-d H:i:s')]);
audit($pdo, 'backup_download', 'system');
