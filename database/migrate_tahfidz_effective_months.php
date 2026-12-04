<?php
// database/migrate_tahfidz_effective_months.php
// Migrasi Idempoten: Menambahkan kolom effective_months (default 10 bulan efektif) pada tabel tahfidz_targets.
require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

$col = Database::fetch(
    "SELECT COUNT(*) AS c
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'tahfidz_targets'
       AND COLUMN_NAME = 'effective_months'"
);

if ((int)($col['c'] ?? 0) === 0) {
    Database::execute(
        "ALTER TABLE `tahfidz_targets`
         ADD COLUMN `effective_months` INT(11) NOT NULL DEFAULT 10 AFTER `target_lines`"
    );
    echo "[OK] Kolom tahfidz_targets.effective_months ditambahkan (DEFAULT 10).\n";
} else {
    echo "[SKIP] Kolom tahfidz_targets.effective_months sudah ada.\n";
}
