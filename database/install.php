<?php
declare(strict_types=1);

/**
 * CLI Installer for Bolaman Plastic Collection Management System
 * Usage: php database/install.php [--seed]
 */

$dbCfg = require dirname(__DIR__) . '/config/database.php';

echo "=== Bolaman Plastic Collection Management System Installer ===\n";
echo "Target DB: {$dbCfg['username']}@{$dbCfg['host']}:{$dbCfg['port']}/{$dbCfg['database']}\n";

try {
    $rootDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbCfg['host'], $dbCfg['port']);
    $pdo = new PDO($rootDsn, $dbCfg['username'], $dbCfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    echo "[OK] Connected to MySQL/MariaDB server (" . $pdo->query('SELECT VERSION()')->fetchColumn() . ")\n";
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Could not connect to MySQL/MariaDB: {$e->getMessage()}\n");
    fwrite(STDERR, "Hint: Ensure MySQL/MariaDB is running and update .env (copy from .env.example).\n");
    exit(1);
}

$dbName = preg_replace('/[^a-zA-Z0-9_]/', '', $dbCfg['database']);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$dbName}`");
echo "[OK] Database `{$dbName}` ready.\n";

$schemaSql = file_get_contents(__DIR__ . '/schema.sql');
if ($schemaSql === false) {
    fwrite(STDERR, "[ERROR] Could not read schema.sql\n");
    exit(1);
}
$pdo->exec($schemaSql);
echo "[OK] Schema applied (all tables created).\n";

$shouldSeed = in_array('--seed', $argv ?? [], true) || !in_array('--no-seed', $argv ?? [], true);
if ($shouldSeed) {
    $seedSql = file_get_contents(__DIR__ . '/seed.sql');
    if ($seedSql === false) {
        fwrite(STDERR, "[ERROR] Could not read seed.sql\n");
        exit(1);
    }
    $pdo->exec($seedSql);
    echo "[OK] Realistic Ghanaian sample data seeded.\n";
    echo "[INFO] Demo password for all test accounts: Bolaman@2026\n";
}

echo "=== Installation complete ===\n";
