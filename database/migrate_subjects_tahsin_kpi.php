<?php
// database/migrate_subjects_tahsin_kpi.php
// Migrasi Idempoten: Menambahkan kolom deputi_kpi_tahsin_category pada tabel subjects untuk mendukung 2 KPI default (Tahfidz & Tahsin) pada mapel TAHTA.
require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

$col = Database::fetch(
    "SELECT COUNT(*) AS c
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'subjects'
       AND COLUMN_NAME = 'deputi_kpi_tahsin_category'"
);

if ((int)($col['c'] ?? 0) === 0) {
    Database::execute(
        "ALTER TABLE `subjects`
         ADD COLUMN `deputi_kpi_tahsin_category` VARCHAR(100) NULL DEFAULT NULL AFTER `deputi_kpi_category`"
    );
    echo "[OK] Kolom subjects.deputi_kpi_tahsin_category ditambahkan.\n";
} else {
    echo "[SKIP] Kolom subjects.deputi_kpi_tahsin_category sudah ada.\n";
}
