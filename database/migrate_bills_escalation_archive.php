<?php
// database/migrate_bills_escalation_archive.php
// Migrasi idempoten: Menambahkan kolom soft-archive per level (kepsek_archived_at & deputi_archived_at)
// pada tabel bills agar siswa yang sudah lunas/selesai dapat dibersihkan dari daftar eskalasi
// tanpa menghapus data keuangan & riwayat pembayaran di Tata Usaha.

require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

$columnsToAdd = [
    'kepsek_archived_at' => "DATETIME NULL DEFAULT NULL",
    'deputi_archived_at' => "DATETIME NULL DEFAULT NULL",
];

foreach ($columnsToAdd as $col => $def) {
    $exists = Database::fetch(
        "SELECT COUNT(*) as c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bills' AND COLUMN_NAME = ?",
        [$col]
    );
    if ((int)($exists['c'] ?? 0) === 0) {
        Database::execute("ALTER TABLE `bills` ADD COLUMN `{$col}` {$def}");
        echo "[OK] Kolom bills.{$col} ditambahkan.\n";
    } else {
        echo "[SKIP] Kolom bills.{$col} sudah ada.\n";
    }
}
