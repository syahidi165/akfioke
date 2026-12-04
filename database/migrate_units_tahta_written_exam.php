<?php
// database/migrate_units_tahta_written_exam.php
// Migrasi Idempoten: Menambahkan kolom tahta_written_exam_enabled pada tabel units (default 0 / nonaktif).
require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

$col = Database::fetch(
    "SELECT COUNT(*) AS c
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'units'
       AND COLUMN_NAME = 'tahta_written_exam_enabled'"
);

if ((int)($col['c'] ?? 0) === 0) {
    Database::execute(
        "ALTER TABLE `units`
         ADD COLUMN `tahta_written_exam_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`"
    );
    echo "[OK] Kolom units.tahta_written_exam_enabled ditambahkan (DEFAULT 0).\n";
} else {
    echo "[SKIP] Kolom units.tahta_written_exam_enabled sudah ada.\n";
}
