<?php
require __DIR__ . '/../inc/bootstrap.php';
require_role('developer');

if (db_driver() === 'mysql') {
    log_aktivitas('Backup DB', 'Mengunduh cadangan database MySQL (.sql).');
    $pdo = db();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $sql = "-- Backup Database Melati Snack (MySQL)\n-- Tanggal: " . date('Y-m-d H:i:s') . "\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    foreach ($tables as $tbl) {
        $create = $pdo->query("SHOW CREATE TABLE `$tbl`")->fetch(PDO::FETCH_NUM);
        $sql .= "DROP TABLE IF EXISTS `$tbl`;\n" . ($create[1] ?? '') . ";\n\n";
        $rows = $pdo->query("SELECT * FROM `$tbl`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = implode('`, `', array_keys($row));
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
            $sql .= "INSERT INTO `$tbl` (`$cols`) VALUES (" . implode(', ', $vals) . ");\n";
        }
        $sql .= "\n";
    }
    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="backup_melatisnack_' . date('Ymd_His') . '.sql"');
    header('Content-Length: ' . strlen($sql));
    echo $sql;
    exit;
}

log_aktivitas('Backup DB', 'Mengunduh cadangan database SQLite.');
$f = DB_FILE; $tmp = tempnam(sys_get_temp_dir(), 'bk');
db()->exec('PRAGMA wal_checkpoint(FULL)'); copy($f, $tmp);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="backup_melatisnack_' . date('Ymd_His') . '.sqlite"');
header('Content-Length: ' . filesize($tmp)); readfile($tmp); unlink($tmp);
