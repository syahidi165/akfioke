<?php
// database/migrate_teacher_subjects_tahsin_kpi.php
// Migrasi Idempoten: Menambahkan kolom deputi_kpi_tahsin_category pada teacher_subjects untuk KPI Tahsin per kelas pada mapel TAHTA.
require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

$col = Database::fetch(
    "SELECT COUNT(*) AS c
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'teacher_subjects'
       AND COLUMN_NAME = 'deputi_kpi_tahsin_category'"
);

if ((int)($col['c'] ?? 0) === 0) {
    Database::execute(
        "ALTER TABLE `teacher_subjects`
         ADD COLUMN `deputi_kpi_tahsin_category` VARCHAR(100) NULL DEFAULT NULL AFTER `deputi_kpi_category`"
    );
    echo "[OK] Kolom teacher_subjects.deputi_kpi_tahsin_category ditambahkan.\n";
} else {
    echo "[SKIP] Kolom teacher_subjects.deputi_kpi_tahsin_category sudah ada.\n";
}
