<?php
/**
 * Migrasi #28: Kolom line_start & line_end + index performa pada tahfidz_setoran_siswa
 * untuk mendukung fitur Mushaf Madinah Interaktif (Highlight Baris 1-15).
 * Idempoten — aman dijalankan berulang.
 */

require_once __DIR__ . '/../core/Database.php';

use Core\Database;

if (php_sapi_name() === 'cli') {
    echo "Menjalankan migrasi tahfidz_setoran_siswa (line_start, line_end, index)...\n";
}

$colStart = Database::fetch(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tahfidz_setoran_siswa' AND COLUMN_NAME = 'line_start'"
);
if (!$colStart) {
    Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD COLUMN line_start TINYINT NULL AFTER page_start");
    if (php_sapi_name() === 'cli') echo "[OK] Kolom line_start ditambahkan.\n";
}

$colEnd = Database::fetch(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tahfidz_setoran_siswa' AND COLUMN_NAME = 'line_end'"
);
if (!$colEnd) {
    Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD COLUMN line_end TINYINT NULL AFTER page_end");
    if (php_sapi_name() === 'cli') echo "[OK] Kolom line_end ditambahkan.\n";
}

$idx = Database::fetch(
    "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tahfidz_setoran_siswa' AND INDEX_NAME = 'idx_tahfidz_student_ta'"
);
if (!$idx) {
    Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD INDEX idx_tahfidz_student_ta (student_id, academic_year_id)");
    if (php_sapi_name() === 'cli') echo "[OK] Index idx_tahfidz_student_ta ditambahkan.\n";
}
