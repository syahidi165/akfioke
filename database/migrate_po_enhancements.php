<?php
// database/migrate_po_enhancements.php
// Migrasi idempoten untuk pembaruan modul Purchase Order (PO) Sarpras:
// 1. Kategori Dokumen PO (Perawatan / Peremajaan) pada purchase_orders.po_category
// 2. Metadata koreksi PO oleh Direktur Pengadaan (last_revised_at, last_revised_by_user_id, last_revised_by_name, revision_count)
// 3. Tabel riwayat koreksi & catatan perubahan purchase_order_revisions

require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

$poColumns = [
    'po_category'             => "VARCHAR(50) NOT NULL DEFAULT 'Perawatan' AFTER `request_date`",
    'last_revised_at'         => "DATETIME NULL DEFAULT NULL AFTER `updated_at`",
    'last_revised_by_user_id' => "INT(11) NULL DEFAULT NULL AFTER `last_revised_at`",
    'last_revised_by_name'    => "VARCHAR(150) NULL DEFAULT NULL AFTER `last_revised_by_user_id`",
    'revision_count'          => "INT(11) NOT NULL DEFAULT 0 AFTER `last_revised_by_name`",
];

foreach ($poColumns as $col => $def) {
    $exists = Database::fetch(
        "SELECT COUNT(*) as c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_orders' AND COLUMN_NAME = ?",
        [$col]
    );
    if ((int)($exists['c'] ?? 0) === 0) {
        Database::execute("ALTER TABLE `purchase_orders` ADD COLUMN `{$col}` {$def}");
        echo "[OK] Kolom purchase_orders.{$col} ditambahkan.\n";
    } else {
        echo "[SKIP] Kolom purchase_orders.{$col} sudah ada.\n";
    }
}

Database::execute(
    "CREATE TABLE IF NOT EXISTS `purchase_order_revisions` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `po_id` INT(11) NOT NULL,
        `revised_by_user_id` INT(11) NOT NULL,
        `revised_by_name` VARCHAR(150) NOT NULL,
        `revision_notes` TEXT NOT NULL,
        `changes_json` LONGTEXT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_po_rev_po_id` (`po_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
);
echo "[OK] Tabel purchase_order_revisions dipastikan tersedia.\n";
