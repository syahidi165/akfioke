<?php
/**
 * Migrasi Idempoten:
 * Menambahkan kolom deputi_kpi_category pada tabel teacher_subjects
 * untuk mendukung Override Standar KPI Deputi per Kelas (1 mapel bisa beda KPI antar kelas).
 */

if (!class_exists('Core\\Database')) {
    require_once __DIR__ . '/../core/Database.php';
}

use Core\Database;

Database::connect();

$colExists = Database::fetch(
    "SELECT COUNT(*) AS cnt
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_subjects' AND COLUMN_NAME = 'deputi_kpi_category'"
);

if ((int)($colExists['cnt'] ?? 0) === 0) {
    Database::execute("ALTER TABLE `teacher_subjects` ADD COLUMN `deputi_kpi_category` VARCHAR(100) NULL DEFAULT NULL AFTER `academic_year_id`");
    echo "[OK] Kolom teacher_subjects.deputi_kpi_category ditambahkan.\n";
} else {
    echo "[SKIP] Kolom teacher_subjects.deputi_kpi_category sudah ada.\n";
}

echo "[DONE] Migrasi migrate_teacher_subjects_kpi selesai.\n";
