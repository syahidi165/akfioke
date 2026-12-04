<?php
/**
 * Migrasi Idempoten:
 * Menambahkan kolom class_id pada tabel tahfidz_halaqah agar 1 halaqah santri terikat ketat pada 1 kelas.
 */

if (!class_exists('Core\\Database')) {
    require_once __DIR__ . '/../core/Database.php';
}

use Core\Database;

Database::connect();

$colExists = Database::fetch(
    "SELECT COUNT(*) AS cnt
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tahfidz_halaqah' AND COLUMN_NAME = 'class_id'"
);

if ((int)($colExists['cnt'] ?? 0) === 0) {
    Database::execute("ALTER TABLE `tahfidz_halaqah` ADD COLUMN `class_id` INT(11) NULL DEFAULT NULL AFTER `tutor_employee_id`");
    echo "[OK] Kolom tahfidz_halaqah.class_id ditambahkan.\n";
} else {
    echo "[SKIP] Kolom tahfidz_halaqah.class_id sudah ada.\n";
}

$idxExists = Database::fetch(
    "SELECT COUNT(*) AS cnt
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tahfidz_halaqah' AND INDEX_NAME = 'idx_halaqah_class'"
);

if ((int)($idxExists['cnt'] ?? 0) === 0) {
    Database::execute("ALTER TABLE `tahfidz_halaqah` ADD INDEX `idx_halaqah_class` (`class_id`)");
    echo "[OK] Index idx_halaqah_class ditambahkan.\n";
}

echo "[DONE] Migrasi migrate_halaqah_class_id selesai.\n";
